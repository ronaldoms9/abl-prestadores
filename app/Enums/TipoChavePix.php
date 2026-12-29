<?php

namespace App\Enums;

use App\Support\Documento;

enum TipoChavePix: string
{
    case Cpf = 'cpf';
    case Cnpj = 'cnpj';
    case Email = 'email';
    case Telefone = 'telefone';
    case Aleatoria = 'aleatoria';

    public function rotulo(): string
    {
        return match ($this) {
            self::Cpf => 'CPF',
            self::Cnpj => 'CNPJ',
            self::Email => 'E-mail',
            self::Telefone => 'Telefone',
            self::Aleatoria => 'Chave aleatória',
        };
    }

    /** Código numérico do campo `tipoChavePix` no UAU (0 CPF/CNPJ, 1 Celular, 2 E-mail, 3 Aleatória). */
    public function codigoUau(): int
    {
        return match ($this) {
            self::Cpf, self::Cnpj => 0,
            self::Telefone => 1,
            self::Email => 2,
            self::Aleatoria => 3,
        };
    }

    public static function deUau(?int $codigo, string $chave = ''): self
    {
        return match ($codigo) {
            0 => strlen(Documento::digitos($chave) ?? '') === 14 ? self::Cnpj : self::Cpf,
            1 => self::Telefone,
            2 => self::Email,
            default => self::Aleatoria,
        };
    }
}
