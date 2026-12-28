<?php

namespace App\Integrations\Uau;

use App\Enums\ModoSincronizacao;
use App\Enums\OrigemSincronizacao;
use App\Enums\StatusSincronizacao;
use App\Integrations\Uau\Jobs\ConcluirSincronizacaoJob;
use App\Integrations\Uau\Jobs\ConciliarPessoasJob;
use App\Integrations\Uau\Jobs\EnviarPessoasPendentesJob;
use App\Integrations\Uau\Jobs\ImportarEmpresasJob;
use App\Integrations\Uau\Jobs\ImportarObrasJob;
use App\Models\Sincronizacao;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Bus\PendingChain;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Cadeia diária de conciliação com o UAU (D5.9 e 5.4 da fatia 5).
 *
 * Roda na fila 'uau' em série: envio das pessoas pendentes -> empresas -> obras ->
 * conciliação de pessoas.
 * Se um elo falhar, os seguintes não rodam. disparar() registra a execução em
 * sincronizacoes (D8.2 da fatia 8); é o que o agendamento e o botão usam.
 *
 * Pessoas em dois modos (fatia 6b): nos dias comuns, só as alteradas no UAU
 * desde a última sincronização concluída; no dia da varredura, todas.
 */
final class Conciliacao
{
    /** Uma sincronização em andamento há mais que isto é dada como interrompida (o uniqueFor dos jobs). */
    public const LIMITE_EM_ANDAMENTO_SEGUNDOS = 3600;

    /** Sem uma completa concluída neste prazo, a próxima é completa (D6b.2). */
    public const DIAS_MAXIMOS_SEM_COMPLETA = 7;

    /** Margem da data "desde" sobre o início da última sincronização concluída (D6b.3). */
    public const DIAS_DE_MARGEM = 1;

    /** @param  CarbonImmutable|null  $alteradasDesde  null: conciliação completa de pessoas. */
    public static function cadeia(?CarbonImmutable $alteradasDesde = null): PendingChain
    {
        return Bus::chain([
            // E1 fatia 7f: o que foi salvo no sistema vai ao UAU na sincronização.
            new EnviarPessoasPendentesJob(),
            new ImportarEmpresasJob(),
            new ImportarObrasJob(),
            new ConciliarPessoasJob($alteradasDesde?->toDateString()),
        ])->onQueue('uau');
    }

    /**
     * Modo da próxima sincronização e, no modo "alteradas", a data a partir da qual
     * pedir as pessoas ao UAU (D6b.2 e D6b.3).
     *
     * @return array{0: ModoSincronizacao, 1: CarbonImmutable|null}
     */
    public static function proximoModo(bool $forcarCompleta = false): array
    {
        $agora = CarbonImmutable::now();
        $completa = [ModoSincronizacao::Completa, null];

        if ($forcarCompleta || $agora->dayOfWeek === (int) config('uau.sincronizacao.dia_completa', 0)) {
            return $completa;
        }

        $ultimaCompleta = Sincronizacao::concluidas()
            ->where('modo', ModoSincronizacao::Completa)
            ->latest('iniciada_em')
            ->first();

        if ($ultimaCompleta === null || $ultimaCompleta->iniciada_em->lt($agora->subDays(self::DIAS_MAXIMOS_SEM_COMPLETA))) {
            return $completa;
        }

        // A última concluída de qualquer modo; existe, porque a completa acima existe.
        $ultima = Sincronizacao::concluidas()->latest('iniciada_em')->first();

        return [
            ModoSincronizacao::Alteradas,
            CarbonImmutable::parse($ultima->iniciada_em)->subDays(self::DIAS_DE_MARGEM)->startOfDay(),
        ];
    }

    /**
     * Registra a sincronização e despacha a cadeia, com um último elo que a
     * conclui e um catch que a marca como falha.
     *
     * @throws SincronizacaoEmAndamento
     */
    public static function disparar(OrigemSincronizacao $origem, bool $forcarCompleta = false): Sincronizacao
    {
        $sincronizacao = Cache::lock('uau:disparar-sincronizacao', 10)->block(5, function () use ($origem, $forcarCompleta) {
            self::encerrarInterrompidas();

            if ($emAndamento = Sincronizacao::emAndamento()->latest('iniciada_em')->first()) {
                throw new SincronizacaoEmAndamento($emAndamento);
            }

            [$modo, $desde] = self::proximoModo($forcarCompleta);

            return Sincronizacao::create([
                'origem' => $origem,
                'modo' => $modo,
                'alteradas_desde' => $desde,
                'status' => StatusSincronizacao::EmAndamento,
                'iniciada_em' => now(),
            ]);
        });

        $id = $sincronizacao->id;
        $desde = $sincronizacao->modo === ModoSincronizacao::Alteradas
            ? CarbonImmutable::parse($sincronizacao->alteradas_desde)
            : null;

        self::cadeia($desde)
            ->append(new ConcluirSincronizacaoJob($id))
            ->catch(function (Throwable $erro) use ($id) {
                Sincronizacao::find($id)?->falhar($erro->getMessage());
            })
            ->dispatch();

        return $sincronizacao;
    }

    private static function encerrarInterrompidas(): void
    {
        Sincronizacao::emAndamento()
            ->where('iniciada_em', '<', now()->subSeconds(self::LIMITE_EM_ANDAMENTO_SEGUNDOS))
            ->get()
            ->each(fn (Sincronizacao $antiga) => $antiga->falhar('Interrompida: o worker parou antes de concluir.'));
    }
}
