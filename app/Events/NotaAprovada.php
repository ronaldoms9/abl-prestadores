<?php

namespace App\Events;

use App\Models\NotaFiscal;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A nota foi aprovada pelo financeiro. GerarTituloAoAprovarNota cria o título a pagar (E5 fatia 6). */
class NotaAprovada
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly NotaFiscal $nota)
    {
    }
}
