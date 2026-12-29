<?php

namespace App\Integrations\Uau\Jobs;

use App\Actions\Cadastros\CatalogoUau;
use App\Integrations\Uau\Exceptions\UauIndisponivel;
use App\Integrations\Uau\UauGateway;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Traz a lista de empresas e obras do UAU para a tela de escolha (E1 fatia 7h).
 *
 * Como o BuscarPessoaUauJob, tenta uma vez só e roda na fila uau-busca: há
 * alguém esperando, e a tela oferece tentar de novo.
 */
class CarregarCatalogoUauJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 200;

    public function __construct()
    {
        $this->onQueue('uau-busca');
    }

    public function handle(UauGateway $uau): void
    {
        try {
            $empresas = $uau->empresasAtivas();
            $obras = $uau->obrasAtivas();
        } catch (UauIndisponivel) {
            CatalogoUau::falhar('O UAU não respondeu agora. Tente de novo.');

            return;
        } catch (Throwable $e) {
            report($e);
            CatalogoUau::falhar('A consulta ao UAU falhou. Tente de novo.');

            return;
        }

        if ($empresas === []) {
            CatalogoUau::falhar('O UAU devolveu uma lista vazia. Tente de novo.');

            return;
        }

        CatalogoUau::guardar($empresas, $obras);
    }

    /** Timeout do worker ou erro fora do handle. */
    public function failed(?Throwable $e): void
    {
        CatalogoUau::falhar('A consulta ao UAU não terminou. Tente de novo.');
    }
}
