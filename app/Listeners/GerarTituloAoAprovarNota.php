<?php

namespace App\Listeners;

use App\Actions\Titulos\GerarTituloPagar;
use App\Events\NotaAprovada;
use Throwable;

/**
 * Nota aprovada vira título a pagar (E5 fatia 6, D6.2). Roda na hora, para o
 * título aparecer na nota. Uma falha aqui não desfaz a aprovação: fica no log
 * de erros e o uau:enviar-titulos gera o que faltar.
 */
class GerarTituloAoAprovarNota
{
    public function __construct(private readonly GerarTituloPagar $gerar)
    {
    }

    public function handle(NotaAprovada $evento): void
    {
        try {
            $this->gerar->executar($evento->nota);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
