<?php

namespace App\Enums;

/** Como a conciliação trata as pessoas (fatia 6b). Empresas e obras são sempre completas. */
enum ModoSincronizacao: string
{
    /** Todas as pessoas do sistema são consultadas no UAU. */
    case Completa = 'completa';

    /** Só as pessoas que o UAU diz terem mudado desde alteradas_desde. */
    case Alteradas = 'alteradas';

    public function rotulo(): string
    {
        return match ($this) {
            self::Completa => 'Completa',
            self::Alteradas => 'Alteradas',
        };
    }
}
