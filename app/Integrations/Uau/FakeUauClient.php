<?php

namespace App\Integrations\Uau;

use App\Enums\StatusIntegracao;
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
        Cache::forever(self::chaveGravada((string) Documento::digitos((string) $pessoa['cpfCnpj'])), $pessoa);

        return $this;
    }

    private static function chaveGravada(string $documento): string
    {
        return "uau-fake:pessoa:{$documento}";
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

        Cache::forever(self::chaveGravada($documento), self::comoConsulta($corpo, $codigo, $documento));

        return ['CodigoPessoa' => $codigo, 'Sucesso' => true, 'Mensagem' => 'Pessoa gravada com sucesso.', 'CampoValidado' => '', 'Tipo' => (int) ($pes['tipo_pes'] ?? 0)];
    }

    /** O corpo de GravarPessoa no formato que a consulta devolve. */
    private static function comoConsulta(array $corpo, int $codigo, string $documento): array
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
