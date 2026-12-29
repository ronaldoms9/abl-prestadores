<?php

namespace App\Integrations\Uau\Data;

use App\Enums\TipoContaBancaria;
use App\Support\Bancos;

/**
 * Conta bancária de `dadosBancarios[]` em Pessoas/ConsultarDadosPessoaPorCpfCnpjEStatus
 * (UAUApi.Models.Pessoa.PessoaBanco).
 */
final readonly class ContaBancariaUau
{
    use LeCamposUau;

    public function __construct(
        public int $banco,
        public string $agencia,
        public string $conta,
        public TipoContaBancaria $tipo,
        public bool $padrao = false,
    ) {
    }

    /** @param  array<string, mixed>  $uau */
    public static function fromArray(array $uau): ?self
    {
        $banco = self::inteiro($uau, 'banco');
        $agencia = self::texto($uau, 'agencia');
        $conta = self::texto($uau, 'conta');

        if ($banco === null || $banco <= 0 || $agencia === null || $conta === null) {
            return null;
        }

        $tipoCodigo = self::inteiro($uau, 'tipo') ?? self::inteiro($uau, 'tipoConta');
        $padrao = self::booleano($uau, 'padrao') ?? false;

        return new self(
            banco: $banco,
            agencia: $agencia,
            conta: $conta,
            tipo: TipoContaBancaria::deUau($tipoCodigo),
            padrao: $padrao,
        );
    }

    public function bancoFormatado(): string
    {
        return Bancos::formatar($this->banco);
    }

    /** Chave natural (banco|agencia|conta) usada na comparação local × UAU. */
    public function chaveNatural(): string
    {
        return self::montarChave($this->banco, $this->agencia, $this->conta);
    }

    public static function montarChave(int $banco, string $agencia, string $conta): string
    {
        return $banco.'|'.mb_strtolower(trim($agencia)).'|'.mb_strtolower(trim($conta));
    }
}
