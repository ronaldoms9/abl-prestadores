<?php

namespace App\Integrations\Uau\Jobs;

use App\Integrations\Uau\UauGateway;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Despacha a consulta no UAU das pessoas do sistema (um ImportarPessoaJob por
 * pessoa). Dois modos (fatia 6b):
 * - completa ($alteradasDesde null): todas as pessoas físicas e jurídicas;
 * - alteradas: pede ao UAU os documentos alterados desde a data e consulta só os
 *   que existem aqui. Os demais (clientes, fornecedores) são ignorados.
 */
class ConciliarPessoasJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TrataFalhaDoUau;

    /** Documentos por consulta whereIn ao cruzar com o banco local. */
    private const LOTE = 500;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public int $timeout = 300;

    public int $uniqueFor = 3600;

    /** @param  string|null  $alteradasDesde  Data (AAAA-MM-DD); null para a conciliação completa. */
    public function __construct(public readonly ?string $alteradasDesde = null)
    {
        $this->onQueue('uau');
    }

    public function uniqueId(): string
    {
        return 'conciliar-pessoas';
    }

    public function handle(UauGateway $uau): void
    {
        $this->executar(function () use ($uau) {
            $this->alteradasDesde === null ? $this->completa() : $this->alteradas($uau);
        });
    }

    private function completa(): void
    {
        $totalPf = 0;
        $totalPj = 0;

        PessoaFisica::query()->lazyById(100)->each(function (PessoaFisica $pf) use (&$totalPf) {
            ImportarPessoaJob::dispatch($pf->cpf);
            $totalPf++;
        });

        PessoaJuridica::query()->lazyById(100)->each(function (PessoaJuridica $pj) use (&$totalPj) {
            ImportarPessoaJob::dispatch($pj->cnpj);
            $totalPj++;
        });

        Log::info("ConciliarPessoasJob: completa, despachadas {$totalPf} PF e {$totalPj} PJ.");
    }

    private function alteradas(UauGateway $uau): void
    {
        $documentos = $uau
            ->comContexto(chaveIdempotencia: "pessoas-alteradas:{$this->alteradasDesde}", tentativa: $this->attempts())
            ->documentosAlteradosDesde(CarbonImmutable::parse($this->alteradasDesde));

        $locais = [];

        foreach (array_chunk($documentos, self::LOTE) as $lote) {
            array_push(
                $locais,
                ...PessoaFisica::query()->whereIn('cpf', $lote)->pluck('cpf')->all(),
                ...PessoaJuridica::query()->whereIn('cnpj', $lote)->pluck('cnpj')->all(),
            );
        }

        foreach (array_unique($locais) as $documento) {
            ImportarPessoaJob::dispatch($documento);
        }

        Log::info(sprintf(
            'ConciliarPessoasJob: alteradas desde %s, %d no UAU, %d no sistema despachadas.',
            $this->alteradasDesde, count($documentos), count(array_unique($locais)),
        ));
    }
}
