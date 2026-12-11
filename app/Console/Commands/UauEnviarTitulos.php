<?php

namespace App\Console\Commands;

use App\Actions\Titulos\EnviarTituloPagar;
use App\Actions\Titulos\GerarTituloPagar;
use App\Enums\StatusNota;
use App\Enums\StatusTituloPagar;
use App\Integrations\Uau\Jobs\EnviarTituloPagarUauJob;
use App\Models\NotaFiscal;
use App\Models\TituloPagar;
use Illuminate\Console\Command;
use Throwable;

/**
 * Gera os títulos que faltam (nota aprovada sem título) e coloca na fila o
 * envio ao UAU dos pendentes e, com --erros, dos que falharam (E5 fatia 6,
 * D6.1). É o passo seguinte a ligar UAU_ENVIAR_TITULOS.
 */
class UauEnviarTitulos extends Command
{
    protected $signature = 'uau:enviar-titulos {--erros : Inclui os títulos com erro no último envio}';

    protected $description = 'Gera os títulos a pagar que faltam e coloca na fila o envio ao UAU';

    public function handle(GerarTituloPagar $gerar): int
    {
        $gerados = 0;

        NotaFiscal::query()->where('status', StatusNota::Aprovada->value)->whereDoesntHave('titulos')
            ->lazyById(100)->each(function (NotaFiscal $nota) use ($gerar, &$gerados) {
                try {
                    $gerados += $gerar->executar($nota)->count();
                } catch (Throwable $e) {
                    $this->error("Nota {$nota->id}: {$e->getMessage()}");
                }
            });

        if ($gerados > 0) {
            $this->info("{$gerados} título(s) gerado(s) de notas aprovadas sem título.");
        }

        if (! EnviarTituloPagar::habilitado()) {
            $this->warn('O envio de títulos ao UAU está desligado (UAU_ENVIAR_TITULOS=false). Nada foi enviado.');

            return self::SUCCESS;
        }

        $situacoes = [StatusTituloPagar::Pendente->value, ...($this->option('erros') ? [StatusTituloPagar::Erro->value] : [])];
        $total = 0;

        TituloPagar::query()->whereIn('status', $situacoes)->select('id')->lazyById(200)
            ->each(function (TituloPagar $titulo) use (&$total) {
                EnviarTituloPagarUauJob::dispatch($titulo->id);
                $total++;
            });

        $this->info("{$total} título(s) colocado(s) na fila uau. Acompanhe em Integrações.");

        return self::SUCCESS;
    }
}
