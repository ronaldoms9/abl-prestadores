<?php

namespace App\Integrations\Uau\Jobs;

use App\Actions\Titulos\EnviarTituloPagar;
use App\Integrations\Uau\Exceptions\UauException;
use App\Integrations\Uau\Exceptions\UauRejeitou;
use App\Models\TituloPagar;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Envia um título a pagar ao UAU (E5 fatia 6, D6.9).
 *
 * UauIndisponivel tenta de novo com o backoff da E1; UauRejeitou e o fim das
 * tentativas marcam o título com erro. Dados locais faltando viram erro dentro
 * da ação, sem chamar o UAU.
 */
class EnviarTituloPagarUauJob implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public int $timeout = 120;

    public int $uniqueFor = 3600;

    public function __construct(public int $tituloId)
    {
        $this->onQueue('uau');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "enviar-titulo:{$this->tituloId}";
    }

    public function handle(EnviarTituloPagar $enviar): void
    {
        $titulo = TituloPagar::withTrashed()->find($this->tituloId);

        if ($titulo === null) {
            return;
        }

        try {
            $status = $enviar->executar($titulo, $this->attempts());
            Log::info("EnviarTituloPagarUauJob: título {$this->tituloId} - {$status->value}");
        } catch (UauRejeitou $e) {
            $this->fail($e);
        }
    }

    public function failed(?Throwable $erro): void
    {
        $titulo = TituloPagar::withTrashed()->find($this->tituloId);

        if ($titulo === null) {
            return;
        }

        $mensagem = match (true) {
            $erro instanceof UauRejeitou => 'O UAU recusou: '.$erro->getMessage(),
            $erro instanceof UauException => 'O UAU não respondeu depois de '.$this->tries.' tentativas: '.$erro->getMessage(),
            default => 'Falha inesperada no envio ao UAU. A equipe técnica foi avisada pelo registro de erros.',
        };

        EnviarTituloPagar::marcarErro($titulo, $mensagem);
    }
}
