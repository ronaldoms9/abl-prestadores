<?php

namespace App\Models\Concerns;

use App\Enums\EnvioUau;
use App\Integrations\Uau\Data\TipoPessoaUau;

/**
 * Situação do envio de uma PF ou PJ ao UAU (E2 fatia 4, D4.2).
 *
 * @property EnvioUau|null $uau_envio
 * @property string|null $uau_envio_erro
 * @property array<string, mixed>|null $uau_retrato
 * @property array<string, array{sistema: mixed, uau: mixed}>|null $uau_conflito
 */
trait EnviaAoUau
{
    public function initializeEnviaAoUau(): void
    {
        $this->mergeFillable(['uau_envio', 'uau_envio_erro', 'uau_retrato', 'uau_conflito']);
        $this->mergeCasts([
            'uau_envio' => EnvioUau::class,
            'uau_retrato' => 'array',
            'uau_conflito' => 'array',
        ]);
    }

    abstract public function tipoUau(): TipoPessoaUau;

    /** CPF ou CNPJ, só dígitos. */
    abstract public function documentoUau(): string;

    /** Nome (PF) ou razão social (PJ). */
    abstract public function nomeUau(): string;

    public function aguardaEnvioUau(): bool
    {
        return $this->uau_envio?->aguardaEnvio() ?? false;
    }
}
