<?php

namespace App\Console\Commands;

use App\Actions\Cadastros\DefinirCentrosDeCusto;
use App\Models\Colaborador;
use App\Models\ColaboradorObra;
use Illuminate\Console\Command;

/**
 * Rateio que começa no futuro só troca a obra principal no dia em que passa a
 * valer (E1 fatia 7d, D7d.4). Roda todo dia de madrugada e só mexe em quem tem
 * rateio que começa hoje ou que já devia ter trocado a principal.
 */
class AtualizarObraPrincipal extends Command
{
    protected $signature = 'colaboradores:atualizar-obra-principal';

    protected $description = 'Atualiza a obra principal dos colaboradores cujo rateio passou a valer';

    public function handle(): int
    {
        $total = 0;

        Colaborador::query()
            ->whereIn('id', ColaboradorObra::query()->whereNotNull('obra_id')->vigentesEm(now())->select('colaborador_id'))
            ->orderBy('id')
            ->each(function (Colaborador $colaborador) use (&$total) {
                $antes = $colaborador->obra_id;
                DefinirCentrosDeCusto::atualizarObraPrincipal($colaborador);
                $total += (int) ($antes !== $colaborador->obra_id);
            });

        $this->info("Obra principal atualizada em {$total} colaborador(es).");

        return self::SUCCESS;
    }
}
