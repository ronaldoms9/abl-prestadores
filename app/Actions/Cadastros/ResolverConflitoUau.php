<?php

namespace App\Actions\Cadastros;

use App\Actions\Uau\EnviarPessoa;
use App\Enums\EnvioUau;
use App\Integrations\Uau\Jobs\EnviarPessoaUauJob;
use App\Integrations\Uau\Mappers\RetratoPessoa;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Support\Auditoria;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Resolve o conflito de uma pessoa com o UAU (E2 fatia 4, D4.7), sem chamar o
 * UAU na tela: os dois lados já estão em uau_conflito.
 *
 * - sistema: aceita o UAU como visto (o retrato vira o lado dele) e refaz o
 *   envio. Se o UAU mudar de novo antes, abre outro conflito.
 * - uau: grava na pessoa os campos do UAU, com auditoria, e ela fica sincronizada.
 */
class ResolverConflitoUau
{
    public const SISTEMA = 'sistema';

    public const UAU = 'uau';

    public function executar(PessoaFisica|PessoaJuridica $pessoa, string $lado): void
    {
        $conflito = $pessoa->uau_conflito;

        if ($pessoa->uau_envio !== EnvioUau::Conflito || ! is_array($conflito) || ! isset($conflito['uau'], $conflito['codigo'])) {
            throw new DomainException('Esta pessoa não tem conflito com o UAU para resolver.');
        }

        $codigo = (int) $conflito['codigo'];
        $outra = $pessoa::withTrashed()->where('uau_codigo', $codigo)->whereKeyNot($pessoa->getKey())->first();

        if ($outra !== null) {
            throw new DomainException("O código {$codigo} do UAU já está ligado a outra pessoa do sistema ({$outra->nomeUau()}). Resolva aquela pessoa primeiro.");
        }

        DB::transaction(function () use ($pessoa, $lado, $conflito, $codigo) {
            if ($lado === self::UAU) {
                // save() normal: a troca dos campos entra no histórico da pessoa.
                $pessoa->fill(RetratoPessoa::atributos($conflito['uau']))->forceFill([
                    'uau_codigo' => $codigo,
                    'uau_retrato' => $conflito['uau'],
                    'uau_envio' => EnvioUau::Sincronizada,
                    'uau_envio_erro' => null,
                    'uau_conflito' => null,
                    'sincronizado_em' => now(),
                ])->save();
            } else {
                $pessoa->forceFill([
                    'uau_codigo' => $codigo,
                    'uau_retrato' => $conflito['uau'],
                    'uau_conflito' => null,
                ])->saveQuietly();
                EnviarPessoa::marcarPendente($pessoa);
                EnviarPessoaUauJob::dispatch($pessoa->getMorphClass(), $pessoa->id);
            }

            Auditoria::registrar('pessoa-uau-conflito-resolvido', $pessoa, [
                'lado' => $lado === self::UAU ? 'Usar o do UAU' : 'Usar o do sistema',
                'campos' => $conflito['campos'] ?? [],
            ], auth()->user());
        });
    }
}
