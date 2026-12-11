<?php

namespace App\Http\Controllers\Notas;

use App\Actions\Titulos\EnviarTituloPagar;
use App\Enums\StatusTituloPagar;
use App\Http\Controllers\Controller;
use App\Integrations\Uau\Jobs\EnviarTituloPagarUauJob;
use App\Models\TituloPagar;
use App\Support\Auditoria;

/** Reenvio manual de um título ao UAU, depois de um erro ou de ligar a chave (E5 fatia 6, D6.10). */
class TituloPagarController extends Controller
{
    public function enviar($id)
    {
        $titulo = TituloPagar::query()->findOrFail($id);

        if ($titulo->status === StatusTituloPagar::Enviado) {
            return response()->json(['success' => false, 'message' => 'Este título já está no UAU (processo '.$titulo->uau_processo.').', 'data' => null], 422);
        }

        if (! EnviarTituloPagar::habilitado()) {
            return response()->json(['success' => false, 'message' => 'O envio de títulos ao UAU está desligado. O título segue pendente.', 'data' => null], 422);
        }

        EnviarTituloPagar::marcarPendente($titulo);
        EnviarTituloPagarUauJob::dispatch($titulo->id);
        Auditoria::registrar('titulo-uau-reenviado', $titulo, ['erro_anterior' => $titulo->getOriginal('uau_erro')]);

        return response()->json(['success' => true, 'message' => 'Título colocado na fila do UAU.', 'data' => []]);
    }
}
