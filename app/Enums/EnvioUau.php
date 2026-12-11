<?php

namespace App\Enums;

/** Situação do envio de uma pessoa ao UAU (E2 fatia 4, D4.2). */
enum EnvioUau: string
{
    case Pendente = 'pendente';
    case Sincronizada = 'sincronizada';
    case Erro = 'erro';
    case Conflito = 'conflito';

    public function rotulo(): string
    {
        return match ($this) {
            self::Pendente => 'Envio ao UAU pendente',
            self::Sincronizada => 'Sincronizada com o UAU',
            self::Erro => 'Erro no envio ao UAU',
            self::Conflito => 'Conflito com o UAU',
        };
    }

    public function cor(): string
    {
        return match ($this) {
            self::Pendente => 'warning',
            self::Sincronizada => 'success',
            self::Erro => 'danger',
            self::Conflito => 'danger',
        };
    }

    /** Com alteração local que o UAU ainda não recebeu: a conciliação não sobrescreve (D4.8). */
    public function aguardaEnvio(): bool
    {
        return $this !== self::Sincronizada;
    }
}
