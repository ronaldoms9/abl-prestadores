<?php

namespace App\Integrations\Uau;

use App\Enums\StatusIntegracao;
use App\Enums\TipoChavePix;
use App\Enums\TipoContaBancaria;
use App\Integrations\Uau\Data\CadastroUau;
use App\Integrations\Uau\Data\ChavePixUau;
use App\Integrations\Uau\Data\EmpresaUau;
use App\Integrations\Uau\Data\ObraUau;
use App\Integrations\Uau\Data\PessoaUau;
use App\Integrations\Uau\Data\ProcessoUau;
use App\Integrations\Uau\Exceptions\UauConfiguracaoInvalida;
use App\Integrations\Uau\Exceptions\UauException;
use App\Integrations\Uau\Exceptions\UauIndisponivel;
use App\Integrations\Uau\Exceptions\UauRejeitou;
use App\Models\IntegracaoLog;
use App\Support\Documento;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Cliente HTTP da UAU API v1.0 (Globaltec).
 *
 * - Todas as rotas são POST relativas à UAU_BASE_URL, com o header
 *   X-INTEGRATION-Authorization. As autenticadas levam também Authorization
 *   com o token da sessão, sem "Bearer" (como na integração do SGTR).
 * - O token fica em cache; um 401 renova o token e repete a chamada uma vez.
 * - Sem retentativa aqui: quem tenta de novo é o job (fatia 5).
 * - Cada requisição, inclusive a autenticação, vira uma linha em integracao_logs.
 */
class UauClient implements UauGateway
{
    private const ROTA_AUTENTICAR = 'Autenticador/AutenticarUsuario';

    /** "status" da consulta de pessoa: 0 ativas, 1 inativas, 2 ambas. */
    private const PESSOAS_ATIVAS_E_INATIVAS = 2;

    /** Acima disso o UAU autentica como cliente, não como usuário (Swagger). */
    private const LOGIN_MAXIMO = 8;

    private ContextoChamada $contexto;

    /** @param  array<string, mixed>  $config  config('uau') */
    public function __construct(
        private readonly RegistroIntegracao $registro,
        private readonly array $config,
    ) {
        $this->validarConfiguracao();
        $this->contexto = new ContextoChamada();
    }

    public function comContexto(?Model $entidade = null, ?string $chaveIdempotencia = null, int $tentativa = 1): static
    {
        $copia = clone $this;
        $copia->contexto = new ContextoChamada($entidade, $chaveIdempotencia, $tentativa);

        return $copia;
    }

    public function empresasAtivas(): array
    {
        return $this->chamar(OperacaoUau::EmpresasAtivas, 'Empresa/ObterEmpresasAtivas', null,
            fn ($json) => array_map(EmpresaUau::fromArray(...), $this->lista($json)));
    }

    public function obrasAtivas(): array
    {
        return $this->chamar(OperacaoUau::ObrasAtivas, 'Obras/ObterObrasAtivas', null,
            fn ($json) => array_map(ObraUau::fromArray(...), $this->lista($json)));
    }

    public function pessoaPorDocumento(string $documento): ?PessoaUau
    {
        $digitos = Documento::digitos($documento)
            ?? throw new InvalidArgumentException('Informe o CPF ou o CNPJ da pessoa.');

        return $this->chamar(
            OperacaoUau::PessoaPorDocumento,
            'Pessoas/ConsultarDadosPessoaPorCpfCnpjEStatus',
            ['cpf_cnpj' => $digitos, 'status' => self::PESSOAS_ATIVAS_E_INATIVAS],
            fn ($json) => ($linha = RespostaUau::objeto($json)) === null ? null : PessoaUau::fromArray($linha),
            naoEncontrada: fn (Response $resposta, $json) => $resposta->status() === 400
                && preg_match($this->config['padrao_nao_encontrada'], RespostaUau::mensagem($json) ?? '') === 1,
        );
    }

    public function gravarPessoa(array $corpo): int
    {
        return $this->chamar(OperacaoUau::GravarPessoa, 'Pessoas/GravarPessoa', $corpo, ResultadoGravacao::codigo(...));
    }

    public function gerarProcessoPagamento(array $corpo): ProcessoUau
    {
        return $this->chamar(OperacaoUau::GerarProcessoPagamento, 'ProcessoPagamento/GerarProcesso', $corpo,
            fn ($json) => ProcessoUau::fromArray(RespostaUau::objeto($json)
                ?? throw new InvalidArgumentException('era esperado o processo de pagamento gerado')));
    }

    public function processosPagamento(int $empresa, string $obra, CarbonInterface $de, CarbonInterface $ate): array
    {
        return $this->chamar(
            OperacaoUau::ConsultarProcessos,
            'ProcessoPagamento/ConsultarProcessos',
            ['EmpresaObraPeriodo' => [
                'EmpresaObra' => [['Empresa' => $empresa, 'Obra' => $obra]],
                'PeriodoInicial' => $de->format('Y-m-d\\T00:00:00'),
                'PeriodoFinal' => $ate->format('Y-m-d\\T23:59:59'),
            ]],
            fn ($json) => is_array($json) ? array_map(ProcessoUau::fromArray(...), RespostaUau::linhas($json))
                : throw new InvalidArgumentException('era esperada uma lista de processos'),
            naoEncontrada: fn (Response $resposta, $json) => $resposta->status() === 400
                && preg_match($this->config['padrao_nao_encontrada'], RespostaUau::mensagem($json) ?? '') === 1,
        ) ?? [];
    }

    public function documentosAlteradosDesde(CarbonInterface $desde): array
    {
        // A data sai do sistema (Conciliacao), nunca de tela: a condição não leva texto de usuário.
        $condicao = sprintf("dataalt_pes >= '%s'", $desde->format($this->config['pessoas_alteradas']['formato_data'] ?? 'Ymd'));

        return $this->chamar(
            OperacaoUau::PessoasAlteradas,
            'Pessoas/ConsultarPessoasPorCondicao',
            ['condicaoConsultarPessoa' => $condicao],
            fn ($json) => self::documentosDe($this->lista($json)),
            naoEncontrada: fn (Response $resposta, $json) => $resposta->status() === 400
                && preg_match($this->config['padrao_nao_encontrada'], RespostaUau::mensagem($json) ?? '') === 1,
            // D6b.6: a lista traz quem não é prestador e a senha do portal; o log guarda só o resumo.
            resumo: fn ($json) => self::resumoDePessoas($json),
        ) ?? [];
    }

    /**
     * Documentos (só dígitos, sem repetir) de linhas PessoasCondicao.
     *
     * @param  list<array<string, mixed>>  $linhas
     * @return list<string>
     */
    public static function documentosDe(array $linhas): array
    {
        $documentos = [];

        foreach ($linhas as $linha) {
            $valor = RespostaUau::valor($linha, 'CpfPessoa');

            if (is_scalar($valor) && ($digitos = Documento::digitos((string) $valor)) !== null) {
                $documentos[$digitos] = true;
            }
        }

        return array_map('strval', array_keys($documentos));
    }

    /** Resumo gravado no log no lugar da lista de pessoas (D6b.6). */
    public static function resumoDePessoas(mixed $json): array
    {
        $linhas = RespostaUau::linhas($json);

        return [
            'total' => count($linhas),
            'codigos' => array_values(array_filter(
                array_map(fn ($linha) => RespostaUau::valor($linha, 'CodigoPessoa'), $linhas),
                fn ($codigo) => is_int($codigo) || (is_string($codigo) && ctype_digit($codigo)),
            )),
        ];
    }

    public function cadastroParaGravar(int $codigo): CadastroUau
    {
        $ler = fn (string $rota, array $corpo) => $this->chamar(OperacaoUau::CadastroPessoa, "Pessoas/{$rota}", $corpo,
            fn ($json) => RespostaUau::linhas($json),
            naoEncontrada: fn (Response $resposta, $json) => $resposta->status() === 400
                && preg_match($this->config['padrao_nao_encontrada'], RespostaUau::mensagem($json) ?? '') === 1,
        ) ?? [];

        $pessoa = $ler('ConsultarPessoaPorChave', ['codigo_pessoa' => $codigo])[0]
            ?? throw new UauRejeitou("O UAU não encontrou a pessoa de código {$codigo}.");

        $enderecos = [];
        foreach ([CadastroUau::ENDERECO_PRINCIPAL, CadastroUau::ENDERECO_COBRANCA, CadastroUau::ENDERECO_COMERCIAL] as $tipo) {
            array_push($enderecos, ...$ler('ConsultarEnderecoPessoasPorChave', ['codigoPessoa' => $codigo, 'tipoEndereco' => $tipo]));
        }

        return CadastroUau::deLinhas($codigo, $pessoa, $enderecos, $ler('ConsultarTelefonePesPorChave', ['codigoPessoa' => $codigo]));
    }

    public function versao(): string
    {
        return $this->chamar(OperacaoUau::Versao, 'ConfigGerais/RetornarVersaoWS', null, function ($json, Response $resposta) {
            $versao = is_scalar($json) ? (string) $json : trim($resposta->body(), " \t\n\r\"");

            return trim($versao) !== '' ? trim($versao) : throw new InvalidArgumentException('a versão veio vazia');
        });
    }

    public function chavesPixPorDocumento(string $documento): array
    {
        $digitos = Documento::digitos($documento)
            ?? throw new InvalidArgumentException('Informe o CPF ou o CNPJ da pessoa.');

        return $this->chamar(
            OperacaoUau::ConsultarChavesPix,
            "ChavePix/Pessoas/Consultar/{$digitos}",
            null,
            fn ($json) => array_values(array_filter(array_map(ChavePixUau::fromArray(...), RespostaUau::linhas($json)))),
            naoEncontrada: fn (Response $resposta, $json) => $resposta->status() === 404
                || ($resposta->status() === 400 && preg_match($this->config['padrao_nao_encontrada'], RespostaUau::mensagem($json) ?? '') === 1),
            metodo: 'GET',
        ) ?? [];
    }

    public function gravarContaBancaria(int $codigoPessoa, int $banco, string $agencia, string $conta, TipoContaBancaria $tipo, bool $padrao): void
    {
        $this->chamar(
            OperacaoUau::GravarContaBancaria,
            'Pessoas/GravarContaBancaria',
            [
                'codigoPessoa' => $codigoPessoa,
                'banco' => $banco,
                'agencia' => $agencia,
                'conta' => $conta,
                'tipo' => $tipo->codigoUau(),
                'padrao' => $padrao,
            ],
            fn () => null,
        );
    }

    public function alterarContaPadrao(int $codigoPessoa, int $banco, string $agencia, string $conta): void
    {
        $this->chamar(
            OperacaoUau::AlterarContaPadrao,
            'Pessoas/AlterarContaPadrao',
            [
                'CodigoPessoa' => $codigoPessoa,
                'CodigoBanco' => $banco,
                'Agencia' => $agencia,
                'Conta' => $conta,
            ],
            fn () => null,
        );
    }

    public function excluirContaBancaria(int $codigoPessoa, int $banco, string $agencia, string $conta): void
    {
        $this->chamar(
            OperacaoUau::ExcluirContaBancaria,
            'Pessoas/ExcluirBancoEContaPorChave',
            [
                'codigoPessoa' => $codigoPessoa,
                'banco' => $banco,
                'agencia' => $agencia,
                'conta' => $conta,
            ],
            fn () => null,
        );
    }

    public function cadastrarChavePix(string $documento, string $chave, TipoChavePix $tipo, bool $padrao, bool $ativo = true): void
    {
        $digitos = Documento::digitos($documento)
            ?? throw new InvalidArgumentException('Informe o CPF ou o CNPJ da pessoa.');

        $this->chamar(
            OperacaoUau::CadastrarChavePix,
            'ChavePix/Pessoas/Cadastrar',
            [
                'cpfCnpj' => $digitos,
                'chavePix' => $chave,
                'tipoChavePix' => $tipo->codigoUau(),
                'chavePixPadrao' => $padrao ? 0 : 1,
                'ativoInativo' => $ativo ? 0 : 1,
            ],
            fn () => null,
        );
    }

    public function atualizarChavePix(string $documento, string $chave, TipoChavePix $tipo, bool $padrao, bool $ativo = true): void
    {
        $digitos = Documento::digitos($documento)
            ?? throw new InvalidArgumentException('Informe o CPF ou o CNPJ da pessoa.');

        $this->chamar(
            OperacaoUau::AtualizarChavePix,
            'ChavePix/Pessoas/Atualizar',
            [
                'cpfCnpj' => $digitos,
                'chavePix' => $chave,
                'tipoChavePix' => $tipo->codigoUau(),
                'chavePixPadrao' => $padrao ? 0 : 1,
                'ativoInativo' => $ativo ? 0 : 1,
            ],
            fn () => null,
        );
    }

    public function excluirChavePix(string $documento, string $chave, TipoChavePix $tipo): void
    {
        $digitos = Documento::digitos($documento)
            ?? throw new InvalidArgumentException('Informe o CPF ou o CNPJ da pessoa.');

        $this->chamar(
            OperacaoUau::ExcluirChavePix,
            'ChavePix/Pessoas/Deletar',
            [
                'cpfCnpj' => $digitos,
                'chavePix' => $chave,
                'tipoChavePix' => $tipo->codigoUau(),
            ],
            fn () => null,
        );
    }

    /**
     * Uma chamada autenticada: envia, renova o token num 401 e interpreta a resposta.
     *
     * @param  Closure(mixed $json, Response $resposta): mixed  $interpretar  Lança InvalidArgumentException se o formato não servir.
     * @param  (Closure(Response, mixed): bool)|null  $naoEncontrada  Falha HTTP que é, na verdade, "não encontrado" (devolve null).
     * @param  (Closure(mixed $json): array)|null  $resumo  O que o log guarda de uma resposta 2xx, no lugar do corpo.
     */
    private function chamar(OperacaoUau $operacao, string $rota, ?array $corpo, Closure $interpretar, ?Closure $naoEncontrada = null, ?Closure $resumo = null, string $metodo = 'POST'): mixed
    {
        $tentativa = $this->enviar($operacao, $rota, $corpo, $this->token(), $metodo);

        if ($tentativa->resposta->status() === 401) {
            $this->registrar($tentativa, StatusIntegracao::Erro, 'Token recusado (401); autenticando de novo.');
            Cache::forget($this->chaveDoToken());
            $tentativa = $this->enviar($operacao, $rota, $corpo, $this->token(), $metodo);
        }

        return $this->concluir($tentativa, $interpretar, $naoEncontrada, $resumo);
    }

    private function concluir(Tentativa $tentativa, Closure $interpretar, ?Closure $naoEncontrada = null, ?Closure $resumo = null): mixed
    {
        $resposta = $tentativa->resposta;
        $json = $resposta->json();

        if (! $resposta->successful()) {
            if ($naoEncontrada !== null && $naoEncontrada($resposta, $json)) {
                $this->registrar($tentativa, StatusIntegracao::Sucesso);

                return null;
            }

            $mensagem = RespostaUau::mensagem($json) ?? "O UAU respondeu HTTP {$resposta->status()}.";
            $log = $this->registrar($tentativa, StatusIntegracao::Erro, trim($mensagem."\n".RespostaUau::detalhe($json)));

            throw $this->excecaoPara($tentativa->operacao, $resposta->status(), $mensagem, $log);
        }

        try {
            $resultado = $interpretar($json, $resposta);
        } catch (UauRejeitou $e) {
            // Recusa que vem com HTTP 200 (ex.: GravarPessoa com "Sucesso": false).
            $log = $this->registrar($tentativa, StatusIntegracao::Erro, $e->getMessage());

            throw new UauRejeitou($e->getMessage(), $resposta->status(), $log?->id, $e);
        } catch (InvalidArgumentException $e) {
            $log = $this->registrar($tentativa, StatusIntegracao::Erro, 'Resposta fora do formato esperado: '.$e->getMessage(),
                $resumo === null ? null : ['resposta' => 'omitida: fora do formato esperado']);

            throw new UauRejeitou('O UAU respondeu fora do formato esperado: '.$e->getMessage().'.', $resposta->status(), $log?->id, $e);
        }

        $this->registrar($tentativa, StatusIntegracao::Sucesso, respostaLogada: $resumo === null ? null : $resumo($json));

        return $resultado;
    }

    private function enviar(OperacaoUau $operacao, string $rota, ?array $corpo, ?string $token, string $metodo = 'POST'): Tentativa
    {
        $correlacao = (string) Str::uuid();
        $inicio = CarbonImmutable::now();
        $relogio = hrtime(true);

        $requisicao = Http::baseUrl(rtrim($this->config['base_url'], '/'))
            ->timeout((int) $this->config['timeout'])
            ->acceptJson()
            ->asJson()
            ->withHeaders(array_filter([
                'X-INTEGRATION-Authorization' => trim($this->config['token_integracao']),
                'X-Correlation-ID' => $correlacao,
                'Authorization' => $token === null ? null : $this->config['authorization_prefixo'].$token,
            ], fn ($valor) => $valor !== null));

        try {
            $resposta = match (strtoupper($metodo)) {
                'GET' => $requisicao->get($rota),
                default => $corpo === null
                    ? $requisicao->withBody('', 'application/json')->post($rota)
                    : $requisicao->post($rota, $corpo),
            };
        } catch (ConnectionException $e) {
            $tentativa = new Tentativa($operacao, $rota, $corpo, null, $inicio, $this->milissegundos($relogio), $correlacao);
            $log = $this->registrar($tentativa, StatusIntegracao::Erro, 'Sem conexão com o UAU: '.$e->getMessage());

            throw new UauIndisponivel('Sem conexão com o UAU ou tempo de resposta esgotado.', null, $log?->id, $e);
        }

        return new Tentativa($operacao, $rota, $corpo, $resposta, $inicio, $this->milissegundos($relogio), $correlacao);
    }

    private function token(): string
    {
        return Cache::remember($this->chaveDoToken(), (int) $this->config['token_ttl'], fn () => $this->autenticar());
    }

    private function autenticar(): string
    {
        $tentativa = $this->enviar(OperacaoUau::Autenticar, self::ROTA_AUTENTICAR, [
            'Login' => $this->config['login'],
            'Senha' => $this->config['senha'],
        ], token: null);

        return $this->concluir($tentativa, fn ($json, Response $resposta) => $this->extrairToken($json, $resposta->body()));
    }

    /** O token vem como string JSON; algumas versões devolvem um objeto (token/Token/access_token). */
    private function extrairToken(mixed $json, string $corpo): string
    {
        $token = match (true) {
            is_string($json) => $json,
            is_array($json) => RespostaUau::valor($json, 'token') ?? RespostaUau::valor($json, 'access_token'),
            default => trim($corpo, " \t\n\r\""),
        };

        if (! is_string($token) || trim($token) === '') {
            throw new InvalidArgumentException('o UAU não devolveu o token de autenticação');
        }

        return trim($token);
    }

    /** O token depende da URL e do login: trocar um deles não reaproveita o token antigo. */
    private function chaveDoToken(): string
    {
        return 'uau.token.'.md5($this->config['base_url'].'|'.$this->config['login']);
    }

    /** @return list<array<string, mixed>> */
    private function lista(mixed $json): array
    {
        // Uma resposta que não é lista não pode virar "nenhum registro ativo":
        // a importação inativaria tudo.
        if (! is_array($json)) {
            throw new InvalidArgumentException('era esperada uma lista');
        }

        return RespostaUau::linhas($json);
    }

    /** @param  array<string, mixed>|null  $respostaLogada  Vai para o log no lugar do corpo recebido. */
    private function registrar(Tentativa $tentativa, StatusIntegracao $status, ?string $erro = null, ?array $respostaLogada = null): ?IntegracaoLog
    {
        $autenticacao = $tentativa->operacao === OperacaoUau::Autenticar;
        $resposta = $tentativa->resposta;

        return $this->registro->registrar(
            operacao: $tentativa->operacao,
            rota: $tentativa->rota,
            // A autenticação não é "sobre" a entidade do job; só a tentativa vale.
            contexto: $autenticacao ? new ContextoChamada(tentativa: $this->contexto->tentativa) : $this->contexto,
            payload: $tentativa->corpo,
            // O corpo de uma autenticação bem-sucedida é o token: nunca vai para o log.
            resposta: $respostaLogada ?? ($autenticacao && $resposta?->successful() ? ['token' => Sanitizador::OCULTO] : $resposta?->body()),
            httpStatus: $resposta?->status(),
            status: $status,
            erro: $erro === '' ? null : $erro,
            executadoEm: $tentativa->inicio,
            duracaoMs: $tentativa->duracaoMs,
            correlacao: $tentativa->correlacao,
        );
    }

    private function excecaoPara(OperacaoUau $operacao, int $status, string $mensagem, ?IntegracaoLog $log): UauException
    {
        if ($status >= 500 || $status === 429) {
            return new UauIndisponivel($mensagem, $status, $log?->id);
        }

        if ($status === 401 && $operacao !== OperacaoUau::Autenticar) {
            $mensagem = 'O UAU recusou o token mesmo depois de uma nova autenticação: '.$mensagem;
        }

        return new UauRejeitou($mensagem, $status, $log?->id);
    }

    private function milissegundos(int $inicio): int
    {
        return (int) round((hrtime(true) - $inicio) / 1_000_000);
    }

    private function validarConfiguracao(): void
    {
        $faltando = array_keys(array_filter([
            'UAU_BASE_URL' => $this->config['base_url'] ?? null,
            'UAU_LOGIN' => $this->config['login'] ?? null,
            'UAU_SENHA' => $this->config['senha'] ?? null,
            'UAU_TOKEN_INTEGRACAO' => $this->config['token_integracao'] ?? null,
        ], fn ($valor) => blank($valor)));

        if ($faltando !== []) {
            throw new UauConfiguracaoInvalida('Configuração do UAU incompleta no .env: '.implode(', ', $faltando).'.');
        }

        $url = (string) $this->config['base_url'];

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new UauConfiguracaoInvalida("UAU_BASE_URL não é uma URL válida: {$url}");
        }

        if ($this->config['exigir_https'] && ! str_starts_with(mb_strtolower($url), 'https://') && ! app()->environment('local', 'testing')) {
            throw new UauConfiguracaoInvalida('UAU_BASE_URL usa http://: login, senha e tokens trafegariam abertos. '
                .'Publique a API em HTTPS ou, só em ambiente controlado, defina UAU_EXIGIR_HTTPS=false.');
        }

        $tamanho = mb_strlen((string) $this->config['login']);

        if ($tamanho > self::LOGIN_MAXIMO) {
            throw new UauConfiguracaoInvalida("UAU_LOGIN tem {$tamanho} caracteres. Com mais de ".self::LOGIN_MAXIMO
                .', o UAU autentica como cliente, não como usuário: use um usuário técnico com até '.self::LOGIN_MAXIMO.'.');
        }
    }
}
