<?php

namespace App\Integrations\Uau\Mappers;

use RuntimeException;

/** Faltam dados locais para montar o título: o UAU não é chamado e não há nova tentativa (D6.8). */
class TituloIncompleto extends RuntimeException
{
}
