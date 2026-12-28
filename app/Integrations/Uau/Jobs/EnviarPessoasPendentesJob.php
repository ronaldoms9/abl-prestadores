<?php

namespace App\Integrations\Uau\Jobs;

use App\Actions\Uau\EnviarPessoa;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Primeiro elo da sincronização (E1 fatia 7f, D7f.2): coloca na fila o envio ao
 * UAU de cada pessoa pendente, antes de empresas, obras e pessoas. Não chama o
 * UAU e não falha por causa dele: cada envio é um EnviarPessoaUauJob à parte.
 */
class EnviarPessoasPendentesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public function __construct()
    {
        $this->onQueue('uau');
    }

    public function handle(): void
    {
        // D7f.3: com a gravação desligada, nada vai e a sincronização segue.
        if (! EnviarPessoa::habilitada()) {
            return;
        }

        Log::info('EnviarPessoasPendentesJob: '.EnviarPessoa::enfileirarPendentes().' envio(s) na fila uau');
    }
}
