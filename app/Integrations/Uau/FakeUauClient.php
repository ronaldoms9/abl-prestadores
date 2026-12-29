<?php

namespace App\Integrations\Uau;

use App\Enums\StatusIntegracao;
use App\Enums\TipoChavePix;
use App\Enums\TipoContaBancaria;
use App\Integrations\Uau\Data\CadastroUau;
use App\Integrations\Uau\Data\ChavePixUau;
use App\Integrations\Uau\Data\ContaBancariaUau;
use App\Integrations\Uau\Data\EmpresaUau;
use App\Integrations\Uau\Data\ObraUau;
use App\Integrations\Uau\Data\PessoaUau;
use App\Integrations\Uau\Data\ProcessoUau;
use App\Integrations\Uau\Exceptions\UauException;
use App\Integrations\Uau\Exceptions\UauRejeitou;
use App\Support\Documento;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use RuntimeException;

/**
 * UAU simulado (UAU_FAKE=true): lê os dados de exemplo de resources/fixtures/uau.
 *
 * - Monta os DTOs com os mesmos fromArray() do cliente real.
 * - Grava integracao_logs como o real, com a rota "fake:...", para a tela de
 *   monitoramento ter o que mostrar em desenvolvimento e na homologação.
 * - Guarda as chamadas e simula falhas, para os testes das fatias seguintes.
 * - Aceita a gravação de pessoas (E2 fatia 4) e guarda a pessoa gravada no
 *   cache, no formato da consulta: a consulta seguinte pelo documento a
 *   encontra. Nada é gravado nos dados de exemplo versionados.
 * - Aceita os processos de pagamento (E5 fatia 6) do mesmo jeito: ficam no
 *   cache e a consulta por empresa, obra e período os devolve.
 */
class FakeUauClient implements UauGateway
{
    private ContextoChamada $contexto;

    /** Chamadas e falhas programadas, compartilhadas com as cópias de comContexto(). */
    private object $estado;

    public function __construct(
        private readonly RegistroIntegracao $registro,
        private readonly string $diretorio,
    ) {
        $this->contexto = new ContextoChamada();
        $this->estado = new class
        {
            /** @var list<array{operacao: OperacaoUau, argumentos: array|null, contexto: ContextoChamada}> */
            public array $chamadas = [];

            /** @var array<string, list<UauException>> */
            public array $falhas = [];
        };
    }

    public function comContexto(?Model $entidade = null, ?string $chaveIdempotencia = null, int $tentativa = 1): static
    {
        $copia = clone $this;
        $copia->contexto = new ContextoChamada($entidade, $chaveIdempotencia, $tentativa);

        return $copia;
    }

    public function empresasAtivas(): array
    {
        return $this->executar(OperacaoUau::EmpresasAtivas, 'Empresa/ObterEmpresasAtivas', null, fn () => $this->ler('empresas-ativas.json'),
            fn ($json) => array_map(EmpresaUau::fromArray(...), RespostaUau::linhas($json)));
    }

    public function obrasAtivas(): array
    {
        return $this->executar(OperacaoUau::ObrasAtivas, 'Obras/ObterObrasAtivas', null, fn () => $this->ler('obras-ativas.json'),
            fn ($json) => array_map(ObraUau::fromArray(...), RespostaUau::linhas($json)));
    }

    public function pessoaPorDocumento(string $documento): ?PessoaUau
    {
        $digitos = Documento::digitos($documento)
            ?? throw new InvalidArgumentException('Informe o CPF ou o CNPJ da pessoa.');

        return $this->executar(
            OperacaoUau::PessoaPorDocumento,
            'Pessoas/ConsultarDadosPessoaPorCpfCnpjEStatus',
            ['cpf_cnpj' => $digitos, 'status' => 2],
            fn () => Cache::get(self::chaveGravada($digitos)) ?? $this->ler("pessoas/{$digitos}.json", obrigatorio: false),
            fn ($json) => ($linha = RespostaUau::objeto($json)) === null ? null : PessoaUau::fromArray($linha),
        );
    }

    public function gravarPessoa(array $corpo): int
    {
        return $this->executar(
            OperacaoUau::GravarPessoa,
            'Pessoas/GravarPessoa',
            $corpo,
            fn () => $this->simularGravacao($corpo),
            ResultadoGravacao::codigo(...),
        );
    }

    public function gerarProcessoPagamento(array $corpo): ProcessoUau
    {
        return $this->executar(
            OperacaoUau::GerarProcessoPagamento,
            'ProcessoPagamento/GerarProcesso',
            $corpo,
            fn () => $this->simularProcesso($corpo),
            fn ($json) => isset($json['Mensagem']) && ! isset($json['NumeroProcesso'])
                ? throw new UauRejeitou((string) $json['Mensagem'], 400)
                : ProcessoUau::fromArray($json),
        );
    }

    public function processosPagamento(int $empresa, string $obra, CarbonInterface $de, CarbonInterface $ate): array
    {
        return $this->executar(
            OperacaoUau::ConsultarProcessos,
            'ProcessoPagamento/ConsultarProcessos',
            ['EmpresaObraPeriodo' => ['EmpresaObra' => [['Empresa' => $empresa, 'Obra' => $obra]], 'PeriodoInicial' => $de->format('Y-m-d'), 'PeriodoFinal' => $ate->format('Y-m-d')]],
            fn () => array_values(array_filter(
                Cache::get(self::CHAVE_PROCESSOS, []),
                fn (array $p) => $p['Empresa'] === $empresa && $p['Obra'] === $obra
                    && CarbonImmutable::parse($p['Data'])->betweenIncluded($de->copy()->startOfDay(), $ate->copy()->endOfDay()),
            )),
            fn ($json) => array_map(ProcessoUau::fromArray(...), RespostaUau::linhas($json)),
        );
    }

    private const CHAVE_PROCESSOS = 'uau-fake:processos';

    /**
     * Valida os obrigatórios do Swagger e guarda o processo no formato da consulta.
     *
     * @return array<string, mixed>  O ProcessoPagamento, ou {Mensagem} na recusa.
     */
    private function simularProcesso(array $corpo): array
    {
        foreach (['Empresa', 'Obra', 'CodigoFornecedor', 'TipoProcesso', 'TipoItem', 'Parametro', 'Parcelas', 'Itens'] as $campo) {
            if (! isset($corpo[$campo]) || $corpo[$campo] === '' || $corpo[$campo] === []) {
                return ['Mensagem' => "Campo obrigatório não informado: {$campo}."];
            }
        }

        foreach ($corpo['Itens'] as $item) {
            foreach (['Item', 'Unidade', 'Quantidade', 'Preco'] as $campo) {
                if (blank($item[$campo] ?? null)) {
                    return ['Mensagem' => "Campo obrigatório do item não informado: {$campo}."];
                }
            }
        }

        Cache::add('uau-fake:proximo-processo', 5000);
        $processo = [
            'Empresa' => (int) $corpo['Empresa'],
            'Obra' => (string) $corpo['Obra'],
            'NumeroProcesso' => (int) Cache::increment('uau-fake:proximo-processo'),
            'CodigoFornecedor' => (int) $corpo['CodigoFornecedor'],
            'TipoProcesso' => (int) $corpo['TipoProcesso'],
            'Data' => CarbonImmutable::now()->format('Y-m-d\\TH:i:s'),
            'Parcelas' => array_map(fn (array $p, int $i) => [
                'Numero' => $i + 1,
                'DataVencimento' => $p['Datavencimento'],
                'Valor' => (float) $p['Valor'],
                'Status' => 0,
                'HistoricoLancamentoContabil' => $corpo['HistoricoLancContabil'] ?? null,
            ], $corpo['Parcelas'], array_keys($corpo['Parcelas'])),
            'Itens' => $corpo['Itens'],
        ];

        Cache::forever(self::CHAVE_PROCESSOS, [...Cache::get(self::CHAVE_PROCESSOS, []), $processo]);

        return $processo;
    }

    /**
     * Pessoa que o UAU simulado passa a devolver na consulta pelo documento,
     * como se tivesse sido gravada lá (para testes de conflito).
     *
     * @param  array<string, mixed>  $pessoa  No formato de Pessoas/ConsultarDadosPessoaPorCpfCnpjEStatus.
     */
    public function definirPessoa(array $pessoa): static
    {
        $documento = (string) Documento::digitos((string) $pessoa['cpfCnpj']);
        Cache::forever(self::chaveGravada($documento), $pessoa);
        self::lembrarDocumento($documento);

        return $this;
    }

    /** A pessoa no formato da consulta pelo documento, para os testes montarem variações. */
    public function pessoaBruta(string $documento): ?array
    {
        $digitos = (string) Documento::digitos($documento);

        return RespostaUau::objeto(Cache::get(self::chaveGravada($digitos)) ?? $this->ler("pessoas/{$digitos}.json", obrigatorio: false));
    }

    private static function chaveGravada(string $documento): string
    {
        return "uau-fake:pessoa:{$documento}";
    }

    private const CHAVE_DOCUMENTOS = 'uau-fake:documentos';

    private static function lembrarDocumento(string $documento): void
    {
        Cache::forever(self::CHAVE_DOCUMENTOS, array_values(array_unique([...Cache::get(self::CHAVE_DOCUMENTOS, []), $documento])));
    }

    private static function chaveCorpo(int $codigo): string
    {
        return "uau-fake:corpo:{$codigo}";
    }

    /**
     * O cadastro no formato da gravação: o último corpo gravado no simulado ou,
     * sem ele, a pessoa da consulta (exemplo versionado ou definirPessoa) traduzida.
     */
    public function cadastroParaGravar(int $codigo): CadastroUau
    {
        return $this->executar(
            OperacaoUau::CadastroPessoa,
            'Pessoas/ConsultarPessoaPorChave',
            ['codigo_pessoa' => $codigo],
            fn () => $this->cadastroSimulado($codigo),
            fn ($json) => $json === null
                ? throw new \App\Integrations\Uau\Exceptions\UauRejeitou("O UAU não encontrou a pessoa de código {$codigo}.")
                : CadastroUau::deLinhas($codigo, $json['pessoa'], $json['enderecos'], $json['telefones']),
        );
    }

    /** @return array{pessoa: array, enderecos: list<array>, telefones: list<array>}|null */
    private function cadastroSimulado(int $codigo): ?array
    {
        $corpo = Cache::get(self::chaveCorpo($codigo));

        if ($corpo !== null) {
            return [
                'pessoa' => $corpo['info_pes'] + ['cod_pes' => $codigo],
                'enderecos' => array_values(array_filter([
                    $corpo['info_pesendereco_principal'] ?? null,
                    $corpo['infopesendereco_cobranca'] ?? null,
                    $corpo['infopesendereco_comercial'] ?? null,
                ])),
                'telefones' => array_slice(json_decode((string) ($corpo['dspes_tel_json'] ?? '[{"PesTel":[]}]'), true)[0]['PesTel'] ?? [], 1),
            ];
        }

        $consulta = $this->consultaPorCodigo($codigo);

        if ($consulta === null) {
            return null;
        }

        return [
            'pessoa' => [
                'cod_pes' => $codigo,
                'nome_pes' => $consulta['nomePessoa'] ?? null,
                'tipo_pes' => $consulta['tipo'] ?? null,
                'cpf_pes' => $consulta['cpfCnpj'] ?? null,
                'dtnasc_pes' => $consulta['dataDeNascimento'] ?? null,
                'email_pes' => $consulta['email'] ?? null,
                'nomefant_pes' => $consulta['nomeFantasia'] ?? null,
                'atinat_pes' => $consulta['pessoaAtiva'] ?? 0,
                'inscrmunic_pes' => $consulta['inscricaoMunicipal'] ?? null,
                'inscrest_pes' => $consulta['inscricaoEstadual'] ?? null,
                'status_pes' => $consulta['status'] ?? 2,
                'intext_pes' => $consulta['pessoaInterna'] ?? 2,
                'usrcad_pes' => $consulta['usuarioCadastro'] ?? 'UAU',
                'login_pes' => $consulta['loguinUauWeb'] ?? null,
            ],
            'enderecos' => array_map(fn (array $e) => [
                'CodPes_pend' => $codigo,
                'Tipo_pend' => $e['tipoEndereco'] ?? 0,
                'Endereco_pend' => $e['endereco'] ?? null,
                'NumEnd_pend' => $e['numeroEndereco'] ?? null,
                'ComplEndereco_pend' => $e['complementoEndereco'] ?? null,
                'Bairro_pend' => $e['bairro'] ?? null,
                'Cidade_pend' => $e['cidade'] ?? null,
                'UF_pend' => $e['uf'] ?? null,
                'CEP_pend' => $e['cep'] ?? null,
                'NumCid_pend' => $e['numeroCidade'] ?? null,
                'NumBrr_pend' => $e['numeroBairro'] ?? null,
                'NumLogr_pend' => $e['numeroLogradouro'] ?? null,
            ], $consulta['enderecos'] ?? []),
            'telefones' => array_map(fn (array $t, int $i) => [
                'ddd_tel' => $t['ddd'] ?? '',
                'fone_tel' => $t['numero'] ?? '',
                'tipo_tel' => $t['tipo'] ?? null,
                'Principal_tel' => $t['principal'] ?? ($i === 0 ? 1 : 0),
            ], $consulta['telefones'] ?? [], array_keys($consulta['telefones'] ?? [])),
        ];
    }

    /** A pessoa da consulta pelo código: as definidas e gravadas no cache, depois os exemplos versionados. */
    private function consultaPorCodigo(int $codigo): ?array
    {
        foreach (Cache::get(self::CHAVE_DOCUMENTOS, []) as $documento) {
            $pessoa = RespostaUau::objeto(Cache::get(self::chaveGravada($documento)));

            if ((int) ($pessoa['codigoPessoa'] ?? 0) === $codigo) {
                return $pessoa;
            }
        }

        foreach (glob(rtrim($this->diretorio, '/').'/pessoas/*.json') ?: [] as $arquivo) {
            $documento = basename($arquivo, '.json');
            $pessoa = Cache::get(self::chaveGravada($documento)) ?? $this->ler("pessoas/{$documento}.json", obrigatorio: false);
            $pessoa = RespostaUau::objeto($pessoa);

            if ((int) ($pessoa['codigoPessoa'] ?? 0) === $codigo) {
                return $pessoa;
            }
        }

        return null;
    }

    /**
     * Valida como o UAU (Sucesso false nos obrigatórios) e guarda a pessoa.
     *
     * @return array<string, mixed>  A resposta de GravarPessoa.
     */
    private function simularGravacao(array $corpo): array
    {
        $pes = $corpo['info_pes'] ?? [];
        $documento = Documento::digitos((string) ($pes['cpf_pes'] ?? '')) ?? '';
        $codigo = (int) ($pes['cod_pes'] ?? 0);

        foreach (['nome_pes', 'usrcad_pes'] as $campo) {
            if (trim((string) ($pes[$campo] ?? '')) === '') {
                return ['CodigoPessoa' => 0, 'Sucesso' => false, 'Mensagem' => 'Campo obrigatório não informado.', 'CampoValidado' => $campo];
            }
        }

        $existente = Cache::get(self::chaveGravada($documento)) ?? $this->ler("pessoas/{$documento}.json", obrigatorio: false);

        if ($codigo === 0 && $existente !== null) {
            return ['CodigoPessoa' => 0, 'Sucesso' => false, 'Mensagem' => 'Já existe pessoa cadastrada com este CPF/CNPJ.', 'CampoValidado' => 'cpf_pes'];
        }

        if ($codigo !== 0 && (int) ($existente['codigoPessoa'] ?? 0) !== $codigo) {
            return ['CodigoPessoa' => 0, 'Sucesso' => false, 'Mensagem' => 'Pessoa não encontrada.', 'CampoValidado' => 'cod_pes'];
        }

        if ($codigo === 0) {
            Cache::add('uau-fake:proximo-codigo', 900000);
            $codigo = (int) Cache::increment('uau-fake:proximo-codigo');
        }

        $dadosBancarios = is_array($existente['dadosBancarios'] ?? null) ? $existente['dadosBancarios'] : [];
        Cache::forever(self::chaveGravada($documento), self::comoConsulta($corpo, $codigo, $documento, $dadosBancarios));
        Cache::forever(self::chaveCorpo($codigo), $corpo);
        self::lembrarDocumento($documento);

        return ['CodigoPessoa' => $codigo, 'Sucesso' => true, 'Mensagem' => 'Pessoa gravada com sucesso.', 'CampoValidado' => '', 'Tipo' => (int) ($pes['tipo_pes'] ?? 0)];
    }

    /** O corpo de GravarPessoa no formato que a consulta devolve. */
    private static function comoConsulta(array $corpo, int $codigo, string $documento, array $dadosBancarios = []): array
    {
        $pes = $corpo['info_pes'];
        $end = $corpo['info_pesendereco_principal'] ?? null;

        return [
            'codigoPessoa' => $codigo,
            'tipo' => (int) $pes['tipo_pes'],
            'cpfCnpj' => $documento,
            'nomePessoa' => $pes['nome_pes'],
            'nomeFantasia' => $pes['nomefant_pes'] ?? null,
            'dataDeNascimento' => $pes['dtnasc_pes'] ?? null,
            'email' => $pes['email_pes'] ?? null,
            'pessoaAtiva' => (int) ($pes['atinat_pes'] ?? 0),
            'inscricaoMunicipal' => $pes['inscrmunic_pes'] ?? null,
            'inscricaoEstadual' => $pes['inscrest_pes'] ?? null,
            'dataDeAlteracao' => CarbonImmutable::now()->format('Y-m-d\\TH:i:s'),
            'dadosBancarios' => $dadosBancarios,
            'enderecos' => $end === null ? [] : [[
                'tipoEndereco' => 0,
                'endereco' => $end['Endereco_pend'] ?? null,
                'numeroEndereco' => $end['NumEnd_pend'] ?? null,
                'complementoEndereco' => $end['ComplEndereco_pend'] ?? null,
                'bairro' => $end['Bairro_pend'] ?? null,
                'cidade' => $end['Cidade_pend'] ?? null,
                'uf' => $end['UF_pend'] ?? null,
                'cep' => $end['CEP_pend'] ?? null,
            ]],
            'telefones' => array_map(fn (array $tel) => [
                'ddd' => $tel['ddd_tel'] ?? null,
                'numero' => $tel['fone_tel'] ?? null,
                'tipo' => $tel['tipo_tel'] ?? null,
            ], array_slice(json_decode((string) ($corpo['dspes_tel_json'] ?? '[{"PesTel":[]}]'), true)[0]['PesTel'] ?? [], 1)),
        ];
    }

    /** As linhas de pessoas-alteradas.json com DataAlteracaoPessoa a partir de $desde (D6b.8). */
    public function documentosAlteradosDesde(CarbonInterface $desde): array
    {
        $dia = $desde->format('Y-m-d');

        return $this->executar(
            OperacaoUau::PessoasAlteradas,
            'Pessoas/ConsultarPessoasPorCondicao',
            ['condicaoConsultarPessoa' => sprintf("dataalt_pes >= '%s'", $desde->format(config('uau.pessoas_alteradas.formato_data', 'Ymd')))],
            fn () => $this->ler('pessoas-alteradas.json', obrigatorio: false),
            fn ($json) => UauClient::documentosDe(self::alteradasDesde($json, $dia)),
            resumo: fn ($json) => UauClient::resumoDePessoas(self::alteradasDesde($json, $dia)),
        );
    }

    /** @return list<array<string, mixed>> */
    private static function alteradasDesde(mixed $json, string $dia): array
    {
        return array_values(array_filter(
            RespostaUau::linhas($json),
            fn ($linha) => substr((string) RespostaUau::valor($linha, 'DataAlteracaoPessoa'), 0, 10) >= $dia,
        ));
    }

    public function versao(): string
    {
        return $this->executar(OperacaoUau::Versao, 'ConfigGerais/RetornarVersaoWS', null, fn () => $this->ler('versao.json'), fn ($json) => (string) $json);
    }

    /** Define as chaves PIX devolvidas pelo simulado para o documento (para testes). */
    public function definirChavesPix(string $documento, array $chaves): static
    {
        $digitos = (string) Documento::digitos($documento);
        Cache::forever(self::chavePix($digitos), array_values($chaves));

        return $this;
    }

    public function chavesPixPorDocumento(string $documento): array
    {
        $digitos = Documento::digitos($documento)
            ?? throw new InvalidArgumentException('Informe o CPF ou o CNPJ da pessoa.');

        return $this->executar(
            OperacaoUau::ConsultarChavesPix,
            "ChavePix/Pessoas/Consultar/{$digitos}",
            null,
            fn () => Cache::get(self::chavePix($digitos)) ?? $this->ler("pix/{$digitos}.json", obrigatorio: false) ?? [],
            fn ($json) => array_values(array_filter(array_map(ChavePixUau::fromArray(...), RespostaUau::linhas($json)))),
        );
    }

    public function gravarContaBancaria(int $codigoPessoa, int $banco, string $agencia, string $conta, TipoContaBancaria $tipo, bool $padrao): void
    {
        $corpo = [
            'codigoPessoa' => $codigoPessoa,
            'banco' => $banco,
            'agencia' => $agencia,
            'conta' => $conta,
            'tipo' => $tipo->codigoUau(),
            'padrao' => $padrao,
        ];

        $this->executar(OperacaoUau::GravarContaBancaria, 'Pessoas/GravarContaBancaria', $corpo, function () use ($codigoPessoa, $banco, $agencia, $conta, $tipo, $padrao, $corpo) {
            $pessoa = $this->consultaPorCodigo($codigoPessoa);

            if ($pessoa !== null) {
                $chave = ContaBancariaUau::montarChave($banco, $agencia, $conta);
                $lista = array_values(array_filter($pessoa['dadosBancarios'] ?? [], function (array $item) use ($chave) {
                    $c = ContaBancariaUau::fromArray($item);

                    return $c === null || $c->chaveNatural() !== $chave;
                }));
                if ($padrao) {
                    $lista = array_map(fn (array $item) => [...$item, 'padrao' => false], $lista);
                }
                $lista[] = ['banco' => $banco, 'agencia' => $agencia, 'conta' => $conta, 'tipo' => $tipo->codigoUau(), 'padrao' => $padrao];
                $pessoa['dadosBancarios'] = $lista;
                $this->definirPessoa($pessoa);
            }

            return $corpo;
        }, fn () => null);
    }

    public function alterarContaPadrao(int $codigoPessoa, int $banco, string $agencia, string $conta): void
    {
        $corpo = [
            'CodigoPessoa' => $codigoPessoa,
            'CodigoBanco' => $banco,
            'Agencia' => $agencia,
            'Conta' => $conta,
        ];

        $this->executar(OperacaoUau::AlterarContaPadrao, 'Pessoas/AlterarContaPadrao', $corpo, function () use ($codigoPessoa, $banco, $agencia, $conta) {
            $pessoa = $this->consultaPorCodigo($codigoPessoa);

            if ($pessoa !== null) {
                $chave = ContaBancariaUau::montarChave($banco, $agencia, $conta);
                $pessoa['dadosBancarios'] = array_map(function (array $item) use ($chave) {
                    $c = ContaBancariaUau::fromArray($item);

                    return [...$item, 'padrao' => $c !== null && $c->chaveNatural() === $chave];
                }, $pessoa['dadosBancarios'] ?? []);
                $this->definirPessoa($pessoa);
            }

            return null;
        }, fn () => null);
    }

    public function excluirContaBancaria(int $codigoPessoa, int $banco, string $agencia, string $conta): void
    {
        $corpo = [
            'codigoPessoa' => $codigoPessoa,
            'banco' => $banco,
            'agencia' => $agencia,
            'conta' => $conta,
        ];

        $this->executar(OperacaoUau::ExcluirContaBancaria, 'Pessoas/ExcluirBancoEContaPorChave', $corpo, function () use ($codigoPessoa, $banco, $agencia, $conta) {
            $pessoa = $this->consultaPorCodigo($codigoPessoa);

            if ($pessoa !== null) {
                $chave = ContaBancariaUau::montarChave($banco, $agencia, $conta);
                $pessoa['dadosBancarios'] = array_values(array_filter($pessoa['dadosBancarios'] ?? [], function (array $item) use ($chave) {
                    $c = ContaBancariaUau::fromArray($item);

                    return $c === null || $c->chaveNatural() !== $chave;
                }));
                $this->definirPessoa($pessoa);
            }

            return null;
        }, fn () => null);
    }

    public function cadastrarChavePix(string $documento, string $chave, TipoChavePix $tipo, bool $padrao, bool $ativo = true): void
    {
        $digitos = Documento::digitos($documento)
            ?? throw new InvalidArgumentException('Informe o CPF ou o CNPJ da pessoa.');

        $corpo = [
            'cpfCnpj' => $digitos,
            'chavePix' => $chave,
            'tipoChavePix' => $tipo->codigoUau(),
            'chavePixPadrao' => $padrao ? 0 : 1,
            'ativoInativo' => $ativo ? 0 : 1,
        ];

        $this->executar(OperacaoUau::CadastrarChavePix, 'ChavePix/Pessoas/Cadastrar', $corpo, function () use ($digitos, $chave, $tipo, $padrao, $ativo) {
            $lista = Cache::get(self::chavePix($digitos)) ?? $this->ler("pix/{$digitos}.json", obrigatorio: false) ?? [];
            $chaveId = ChavePixUau::montarChave($tipo, $chave);
            $lista = array_values(array_filter($lista, function (array $item) use ($chaveId) {
                $p = ChavePixUau::fromArray($item);

                return $p === null || $p->chaveNatural() !== $chaveId;
            }));
            if ($padrao) {
                $lista = array_map(fn (array $item) => [...$item, 'chavePixPadrao' => 1], $lista);
            }
            $lista[] = [
                'chavePix' => $chave,
                'tipoChavePix' => $tipo->codigoUau(),
                'chavePixPadrao' => $padrao ? 0 : 1,
                'ativoInativo' => $ativo ? 0 : 1,
            ];
            Cache::forever(self::chavePix($digitos), $lista);

            return 'OK';
        }, fn () => null);
    }

    public function atualizarChavePix(string $documento, string $chave, TipoChavePix $tipo, bool $padrao, bool $ativo = true): void
    {
        $digitos = Documento::digitos($documento)
            ?? throw new InvalidArgumentException('Informe o CPF ou o CNPJ da pessoa.');

        $corpo = [
            'cpfCnpj' => $digitos,
            'chavePix' => $chave,
            'tipoChavePix' => $tipo->codigoUau(),
            'chavePixPadrao' => $padrao ? 0 : 1,
            'ativoInativo' => $ativo ? 0 : 1,
        ];

        $this->executar(OperacaoUau::AtualizarChavePix, 'ChavePix/Pessoas/Atualizar', $corpo, function () use ($digitos, $chave, $tipo, $padrao, $ativo) {
            $lista = Cache::get(self::chavePix($digitos)) ?? $this->ler("pix/{$digitos}.json", obrigatorio: false) ?? [];
            $chaveId = ChavePixUau::montarChave($tipo, $chave);
            $lista = array_map(function (array $item) use ($chaveId, $padrao, $ativo) {
                $p = ChavePixUau::fromArray($item);

                if ($p !== null && $p->chaveNatural() === $chaveId) {
                    return [...$item, 'chavePixPadrao' => $padrao ? 0 : 1, 'ativoInativo' => $ativo ? 0 : 1];
                }

                return $padrao ? [...$item, 'chavePixPadrao' => 1] : $item;
            }, $lista);
            Cache::forever(self::chavePix($digitos), $lista);

            return 'OK';
        }, fn () => null);
    }

    public function excluirChavePix(string $documento, string $chave, TipoChavePix $tipo): void
    {
        $digitos = Documento::digitos($documento)
            ?? throw new InvalidArgumentException('Informe o CPF ou o CNPJ da pessoa.');

        $corpo = [
            'cpfCnpj' => $digitos,
            'chavePix' => $chave,
            'tipoChavePix' => $tipo->codigoUau(),
        ];

        $this->executar(OperacaoUau::ExcluirChavePix, 'ChavePix/Pessoas/Deletar', $corpo, function () use ($digitos, $chave, $tipo) {
            $lista = Cache::get(self::chavePix($digitos)) ?? $this->ler("pix/{$digitos}.json", obrigatorio: false) ?? [];
            $chaveId = ChavePixUau::montarChave($tipo, $chave);
            $lista = array_values(array_filter($lista, function (array $item) use ($chaveId) {
                $p = ChavePixUau::fromArray($item);

                return $p === null || $p->chaveNatural() !== $chaveId;
            }));
            Cache::forever(self::chavePix($digitos), $lista);

            return 'OK';
        }, fn () => null);
    }

    private static function chavePix(string $documento): string
    {
        return "uau-fake:pix:{$documento}";
    }

    /**
     * Faz as próximas $vezes chamadas da operação falharem com $erro, para
     * testar a retentativa dos jobs. Depois disso, a operação volta ao normal.
     */
    public function falharEm(OperacaoUau $operacao, UauException $erro, int $vezes = 1): static
    {
        $this->estado->falhas[$operacao->value] = [
            ...($this->estado->falhas[$operacao->value] ?? []),
            ...array_fill(0, $vezes, $erro),
        ];

        return $this;
    }

    /** @return list<array{operacao: OperacaoUau, argumentos: array|null, contexto: ContextoChamada}> */
    public function chamadas(?OperacaoUau $operacao = null): array
    {
        return array_values(array_filter(
            $this->estado->chamadas,
            fn ($chamada) => $operacao === null || $chamada['operacao'] === $operacao,
        ));
    }

    /**
     * @param  Closure(): mixed  $responder  O corpo que o "UAU" devolve.
     * @param  Closure(mixed $json): mixed  $interpretar
     * @param  (Closure(mixed $json): array)|null  $resumo  O que o log guarda no lugar da resposta, como no UauClient.
     */
    private function executar(OperacaoUau $operacao, string $rota, ?array $payload, Closure $responder, Closure $interpretar, ?Closure $resumo = null): mixed
    {
        $this->estado->chamadas[] = ['operacao' => $operacao, 'argumentos' => $payload, 'contexto' => $this->contexto];
        $inicio = CarbonImmutable::now();

        if (($this->estado->falhas[$operacao->value] ?? []) !== []) {
            $erro = array_shift($this->estado->falhas[$operacao->value]);
            $this->registrar($operacao, $rota, $payload, null, $erro->httpStatus, StatusIntegracao::Erro, $erro->getMessage(), $inicio);

            throw $erro;
        }

        $json = $responder();

        try {
            $resultado = $interpretar($json);
        } catch (UauException $e) {
            // Recusa com HTTP 200, como o "Sucesso": false do GravarPessoa.
            $this->registrar($operacao, $rota, $payload, $json, 200, StatusIntegracao::Erro, $e->getMessage(), $inicio);

            throw $e;
        }

        $this->registrar($operacao, $rota, $payload, $resumo === null ? $json : $resumo($json), 200, StatusIntegracao::Sucesso, null, $inicio);

        return $resultado;
    }

    private function ler(string $arquivo, bool $obrigatorio = true): mixed
    {
        $caminho = rtrim($this->diretorio, '/').'/'.$arquivo;

        if (! is_file($caminho)) {
            return $obrigatorio
                ? throw new RuntimeException("Dado de exemplo do UAU não encontrado: {$caminho}")
                : null;
        }

        return json_decode(file_get_contents($caminho), true, flags: JSON_THROW_ON_ERROR);
    }

    private function registrar(OperacaoUau $operacao, string $rota, ?array $payload, mixed $resposta, ?int $httpStatus, StatusIntegracao $status, ?string $erro, CarbonImmutable $inicio): void
    {
        $this->registro->registrar(
            operacao: $operacao,
            rota: 'fake:'.$rota,
            contexto: $this->contexto,
            payload: $payload,
            resposta: $resposta,
            httpStatus: $httpStatus,
            status: $status,
            erro: $erro,
            executadoEm: $inicio,
            duracaoMs: 0,
        );
    }
}
