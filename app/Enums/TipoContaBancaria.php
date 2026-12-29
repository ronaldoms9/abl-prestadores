<?php

namespace App\Enums;

enum TipoContaBancaria: string
{
    case Corrente = 'corrente';
    case Poupanca = 'poupanca';
    case Fgts = 'fgts';
    case Salario = 'salario';

    public function rotulo(): string
    {
        return match ($this) {
            self::Corrente => 'Conta corrente',
            self::Poupanca => 'Poupança',
            self::Fgts => 'Conta FGTS',
            self::Salario => 'Conta salário',
        };
    }

    /** Código numérico do campo `tipo` no UAU (0 Corrente, 1 Poupança, 2 FGTS, 3 Salário). */
    public function codigoUau(): int
    {
        return match ($this) {
            self::Corrente => 0,
            self::Poupanca => 1,
            self::Fgts => 2,
            self::Salario => 3,
        };
    }

    public static function deUau(?int $codigo): self
    {
        return match ($codigo) {
            1 => self::Poupanca,
            2 => self::Fgts,
            3 => self::Salario,
            default => self::Corrente,
        };
    }
}
