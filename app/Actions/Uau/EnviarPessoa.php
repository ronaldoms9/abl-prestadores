<?php

namespace App\Actions\Uau;

use App\Enums\EnvioUau;
use App\Integrations\Uau\Data\ChavePixUau;
use App\Integrations\Uau\Data\ContaBancariaUau;
use App\Integrations\Uau\Data\PessoaUau;
use App\Integrations\Uau\Exceptions\UauException;
use App\Integrations\Uau\Exceptions\UauRejeitou;
use App\Integrations\Uau\Mappers\PessoaUauPayload;
use App\Integrations\Uau\Mappers\RetratoPessoa;
use App\Integrations\Uau\UauGateway;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Support\Bancos;

/**
 * Grava uma PF ou PJ no UAU (E2 fatia 4, D4.5). Chamada só pelo EnviarPessoaUauJob,
 * que a sincronização põe na fila para as pendentes (E1 fatia 7f).
 *
 * Sempre consulta antes de gravar: é o que evita incluir a mesma pessoa duas
 * vezes quando uma inclusão dá timeout depois de gravar, e o que detecta uma
 * mudança feita no UAU (conflito). Roda fora de transação, para o rollback não
 * apagar o log das chamadas.
 */
class EnviarPessoa
{
    /**
     * O gateway é pedido só depois de conferir a chave: com o cliente real e a
     * gravação desligada, nem a configuração do UAU precisa estar completa.
     *
     * @param  (\Closure(): UauGateway)|null  $uau
     */
    public function __construct(private readonly ?\Closure $uau = null)
    {
    }

    private function gateway(): UauGateway
    {
        return $this->uau !== null ? ($this->uau)() : app(UauGateway::class);
    }

    /** O cliente real só grava com UAU_GRAVAR_PESSOAS ligada; o simulado, sempre (D4.1). */
    public static function habilitada(): bool
    {
        return (bool) config('uau.fake') || (bool) config('uau.gravar_pessoas');
    }

    /** Marca a pessoa para envio, depois de uma alteração local. */
    public static function marcarPendente(PessoaFisica|PessoaJuridica $pessoa): void
    {
        $pessoa->forceFill(['uau_envio' => EnvioUau::Pendente, 'uau_envio_erro' => null])->saveQuietly();
    }

    /**
     * Coloca na fila 'uau' o envio de cada PF e PJ pendente (e, com $comErros,
     * das que tiveram erro). Conflitos ficam de fora: pedem a escolha do RH.
     * Usado pela sincronização (E1 fatia 7f) e pelo uau:enviar-pessoas.
     */
    public static function enfileirarPendentes(bool $comErros = false): int
    {
        $situacoes = [EnvioUau::Pendente->value, ...($comErros ? [EnvioUau::Erro->value] : [])];
        $total = 0;

        foreach ([PessoaFisica::class, PessoaJuridica::class] as $model) {
            $model::query()->whereIn('uau_envio', $situacoes)->select('id')->lazyById(200)
                ->each(function ($pessoa) use (&$total) {
                    \App\Integrations\Uau\Jobs\EnviarPessoaUauJob::dispatch($pessoa->getMorphClass(), $pessoa->id);
                    $total++;
                });
        }

        return $total;
    }

    public static function marcarErro(PessoaFisica|PessoaJuridica $pessoa, string $mensagem): void
    {
        $pessoa->forceFill(['uau_envio' => EnvioUau::Erro, 'uau_envio_erro' => $mensagem])->saveQuietly();
    }

    /**
     * @throws UauRejeitou O UAU recusou a gravação ou devolveu outra pessoa.
     * @throws \App\Integrations\Uau\Exceptions\UauIndisponivel
     */
    public function executar(PessoaFisica|PessoaJuridica $pessoa, int $tentativa = 1): EnvioUau
    {
        if ($pessoa->trashed()) {
            return $pessoa->uau_envio ?? EnvioUau::Pendente;
        }

        if (! self::habilitada()) {
            self::marcarPendente($pessoa);

            return EnvioUau::Pendente;
        }

        $uau = $this->gateway()->comContexto(
            entidade: $pessoa,
            chaveIdempotencia: 'pessoa:'.$pessoa->getMorphClass().':'.$pessoa->getKey().':'.$pessoa->updated_at?->timestamp,
            tentativa: $tentativa,
        );
        $documento = $pessoa->documentoUau();
        $local = RetratoPessoa::deModel($pessoa);
        $remota = $uau->pessoaPorDocumento($documento);

        if ($remota === null) {
            if ($pessoa->uau_codigo !== null) {
                return $this->erro($pessoa, "O UAU não encontra mais esta pessoa pelo CPF/CNPJ (código {$pessoa->uau_codigo} no sistema). "
                    .'Confira no UAU antes de enviar de novo.');
            }

            $codigo = $uau->gravarPessoa(PessoaUauPayload::corpo($pessoa, null, self::usuario()));

            // O código fica gravado antes da releitura: se ela falhar, a nova tentativa altera em vez de incluir.
            $pessoa->forceFill(['uau_codigo' => $codigo, 'uau_retrato' => $local])->saveQuietly();

            $this->sincronizarFinanceiroNoUau($pessoa, $uau, $codigo, []);

            return $this->confirmar($pessoa, $uau, $local);
        }

        if ($remota->documento !== $documento) {
            throw new UauRejeitou('O UAU devolveu a resposta de outra pessoa.');
        }

        $retratoUau = RetratoPessoa::deUau($remota);

        if ($pessoa->uau_codigo !== null && (int) $pessoa->uau_codigo !== $remota->codigo) {
            return $this->erro($pessoa, "O UAU tem este CPF/CNPJ com o código {$remota->codigo}, e o sistema guarda o código {$pessoa->uau_codigo}.");
        }

        if ($pessoa->uau_codigo === null) {
            return $this->conflito($pessoa, $remota, $local, $retratoUau,
                'A pessoa já existe no UAU. Escolha qual cadastro vale antes de gravar.');
        }

        if ($this->mudouNoUau($pessoa, $remota, $retratoUau)) {
            return $this->conflito($pessoa, $remota, $local, $retratoUau,
                'A pessoa foi alterada no UAU depois da última sincronização.');
        }

        if (RetratoPessoa::diferencas($local, $retratoUau) === []) {
            $this->sincronizarFinanceiroNoUau($pessoa, $uau, $remota->codigo, $remota->dadosBancarios);

            return $this->sincronizada($pessoa, $retratoUau, $remota);
        }

        // D7e.2: a alteração parte do cadastro do UAU, para não apagar o que o sistema não conhece.
        $cadastro = $uau->cadastroParaGravar($remota->codigo);

        if ($cadastro->temAcessoUauWeb) {
            return $this->erro($pessoa, 'A pessoa tem acesso ao UAU Web (login no cadastro do UAU). O sistema não a grava, '
                .'porque a gravação apagaria esse acesso: faça a alteração direto no UAU.');
        }

        $uau->gravarPessoa(PessoaUauPayload::corpo($pessoa, $cadastro, self::usuario(), $pessoa->uau_retrato));
        $pessoa->forceFill(['uau_retrato' => $local])->saveQuietly();

        $this->sincronizarFinanceiroNoUau($pessoa, $uau, $remota->codigo, $remota->dadosBancarios);

        return $this->confirmar($pessoa, $uau, $local);
    }

    /**
     * Relê a pessoa depois de gravar: o retrato passa a ser o que o UAU guardou,
     * com a formatação dele, para a próxima alteração não ver um falso conflito.
     */
    private function confirmar(PessoaFisica|PessoaJuridica $pessoa, UauGateway $uau, array $local): EnvioUau
    {
        $gravada = $uau->pessoaPorDocumento($pessoa->documentoUau());

        return $this->sincronizada($pessoa, $gravada === null ? $local : RetratoPessoa::deUau($gravada), $gravada);
    }

    /**
     * O UAU mudou desde a última sincronização (D4.6): pelo retrato; sem ele,
     * pela data de alteração; sem as duas, não há como saber e o envio segue.
     */
    private function mudouNoUau(PessoaFisica|PessoaJuridica $pessoa, PessoaUau $remota, array $retratoUau): bool
    {
        if ($pessoa->uau_retrato !== null) {
            return RetratoPessoa::diferencas($pessoa->uau_retrato, $retratoUau) !== [];
        }

        return $remota->alteradaEm !== null
            && $pessoa->uau_alterado_em !== null
            && $remota->alteradaEm->gt($pessoa->uau_alterado_em);
    }

    private function sincronizada(PessoaFisica|PessoaJuridica $pessoa, array $retrato, ?PessoaUau $remota): EnvioUau
    {
        $pessoa->forceFill([
            'uau_envio' => EnvioUau::Sincronizada,
            'uau_envio_erro' => null,
            'uau_conflito' => null,
            'uau_retrato' => $retrato,
            'uau_alterado_em' => $remota?->alteradaEm ?? $pessoa->uau_alterado_em,
            'sincronizado_em' => now(),
        ])->saveQuietly();

        return EnvioUau::Sincronizada;
    }

    private function conflito(PessoaFisica|PessoaJuridica $pessoa, PessoaUau $remota, array $local, array $retratoUau, string $motivo): EnvioUau
    {
        $pessoa->forceFill([
            'uau_envio' => EnvioUau::Conflito,
            'uau_envio_erro' => null,
            'uau_conflito' => [
                'motivo' => $motivo,
                'codigo' => $remota->codigo,
                'campos' => RetratoPessoa::diferencas($local, $retratoUau),
                'sistema' => $local,
                'uau' => $retratoUau,
                'detectado_em' => now()->toIso8601String(),
            ],
        ])->saveQuietly();

        return EnvioUau::Conflito;
    }

    private function erro(PessoaFisica|PessoaJuridica $pessoa, string $mensagem): EnvioUau
    {
        self::marcarErro($pessoa, $mensagem);

        return EnvioUau::Erro;
    }

    /**
     * Espelha contas bancárias e chaves PIX locais no UAU (E2 fatia 4b):
     * inclui novas/alteradas, define a principal e exclui as removidas.
     *
     * @param  list<ContaBancariaUau>  $contasRemotas
     */
    private function sincronizarFinanceiroNoUau(PessoaFisica|PessoaJuridica $pessoa, UauGateway $uau, int $codigoPessoa, array $contasRemotas): void
    {
        $this->sincronizarContasNoUau($pessoa, $uau, $codigoPessoa, $contasRemotas);
        $this->sincronizarPixNoUau($pessoa, $uau);
    }

    /** @param  list<ContaBancariaUau>  $contasRemotas */
    private function sincronizarContasNoUau(PessoaFisica|PessoaJuridica $pessoa, UauGateway $uau, int $codigoPessoa, array $contasRemotas): void
    {
        $remotasPorChave = [];
        foreach ($contasRemotas as $remota) {
            $remotasPorChave[$remota->chaveNatural()] = $remota;
        }

        $locais = $pessoa->dadosBancarios()->get();
        $locaisPorChave = [];
        $principalLocal = null;

        foreach ($locais as $conta) {
            $codigoBanco = Bancos::codigo($conta->banco);
            if ($codigoBanco === null) {
                continue;
            }

            $chave = ContaBancariaUau::montarChave($codigoBanco, $conta->agencia, $conta->conta);
            $locaisPorChave[$chave] = [$codigoBanco, $conta];

            $remota = $remotasPorChave[$chave] ?? null;
            if ($remota === null || $remota->tipo !== $conta->tipo) {
                $uau->gravarContaBancaria($codigoPessoa, $codigoBanco, $conta->agencia, $conta->conta, $conta->tipo, (bool) $conta->principal);
            }

            if ($conta->principal) {
                $principalLocal = [$chave, $codigoBanco, $conta];
            }
        }

        foreach ($remotasPorChave as $chave => $remota) {
            if (! isset($locaisPorChave[$chave])) {
                $uau->excluirContaBancaria($codigoPessoa, $remota->banco, $remota->agencia, $remota->conta);
            }
        }

        if ($principalLocal !== null) {
            [$chavePrincipal, $codigoBanco, $contaPrincipal] = $principalLocal;
            if (($remotasPorChave[$chavePrincipal] ?? null)?->padrao !== true) {
                $uau->alterarContaPadrao($codigoPessoa, $codigoBanco, $contaPrincipal->agencia, $contaPrincipal->conta);
            }
        }
    }

    private function sincronizarPixNoUau(PessoaFisica|PessoaJuridica $pessoa, UauGateway $uau): void
    {
        $documento = $pessoa->documentoUau();
        $locais = $pessoa->chavesPix()->get();

        try {
            $remotas = $uau->chavesPixPorDocumento($documento);
        } catch (UauException $e) {
            if ($locais->isEmpty()) {
                return;
            }

            throw $e;
        }

        $remotasPorChave = [];
        foreach ($remotas as $remota) {
            $remotasPorChave[$remota->chaveNatural()] = $remota;
        }

        $locaisPorChave = [];
        foreach ($locais as $chavePix) {
            $chaveId = ChavePixUau::montarChave($chavePix->tipo, $chavePix->chave);
            $locaisPorChave[$chaveId] = $chavePix;
            $remota = $remotasPorChave[$chaveId] ?? null;

            if ($remota === null) {
                $uau->cadastrarChavePix($documento, $chavePix->chave, $chavePix->tipo, (bool) $chavePix->principal, (bool) $chavePix->ativo);
            } elseif ($remota->padrao !== (bool) $chavePix->principal || $remota->ativo !== (bool) $chavePix->ativo) {
                $uau->atualizarChavePix($documento, $chavePix->chave, $chavePix->tipo, (bool) $chavePix->principal, (bool) $chavePix->ativo);
            }
        }

        foreach ($remotasPorChave as $chaveId => $remota) {
            if (! isset($locaisPorChave[$chaveId])) {
                $uau->excluirChavePix($documento, $remota->chave, $remota->tipo);
            }
        }
    }

    private static function usuario(): string
    {
        // P36: o autor é o usuário de login na API; o UAU guarda os usuários em maiúsculas.
        return mb_strtoupper((string) (config('uau.usuario_cadastro') ?: config('uau.login') ?: 'abl-prestadores'));
    }
}
