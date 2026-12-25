<?php

namespace App\Actions\Pessoas;

use RuntimeException;

/** Carga de planilha que não pode ser reprocessada; a mensagem diz o motivo (D5c.1). */
class CargaNaoReprocessavel extends RuntimeException
{
}
