<?php

namespace App\Integrations\Uau\Data;

use App\Enums\TipoChavePix;

/**
 * Chave PIX de GET ChavePix/Pessoas/Consultar/{cpfCnpj}
 * (UAUApi.Models.ChavePix.ChavePixResponse).
 */
final readonly class ChavePixUau
{
    use LeCamposUau;

    public function __construct(
        public string $chave,
        public TipoChavePix $tipo,
        public bool $padrao = false,
        public bool $ativo = true,
    ) {
    }

    /** @param  array<string, mixed>  $uau */
    public static function fromArray(array $uau): ?self
    {
        $chave = self::texto($uau, 'chavePix');

        if ($chave === null) {
            return null;
        }

        $tipo = TipoChavePix::deUau(self::inteiro($uau, 'tipoChavePix'), $chave);
        // No UAU: chavePixPadrao 0 = SIM, 1 = NÃO; ativoInativo 0 = ATIVO, 1 = INATIVO.
        $padrao = self::inteiro($uau, 'chavePixPadrao') === 0;
        $ativo = self::inteiro($uau, 'ativoInativo') !== 1;

        return new self(
            chave: $chave,
            tipo: $tipo,
            padrao: $padrao,
            ativo: $ativo,
        );
    }

    /** Chave natural (tipoUau|chave) usada na comparação local × UAU. */
    public function chaveNatural(): string
    {
        return self::montarChave($this->tipo, $this->chave);
    }

    public static function montarChave(TipoChavePix $tipo, string $chave): string
    {
        return $tipo->codigoUau().'|'.mb_strtolower(trim($chave));
    }
}
