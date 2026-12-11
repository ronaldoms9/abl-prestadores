<?php

namespace App\Enums;

enum StatusTituloPagar: string
{
    case Pendente = 'pendente';
    case Enviado = 'enviado';
    case Erro = 'erro';

    public function rotulo(): string
    {
        return match ($this) {
            self::Pendente => 'Pendente',
            self::Enviado => 'Enviado ao UAU',
            self::Erro => 'Erro',
        };
    }

    public function cor(): string
    {
        return match ($this) {
            self::Pendente => 'warning',
            self::Enviado => 'success',
            self::Erro => 'danger',
        };
    }

    /** Pode ser enviado de novo pela tela ou pelo comando. */
    public function aguardaEnvio(): bool
    {
        return $this !== self::Enviado;
    }
}
