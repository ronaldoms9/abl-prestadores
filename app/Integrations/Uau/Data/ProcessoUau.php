<?php

namespace App\Integrations\Uau\Data;

use Carbon\CarbonImmutable;

/**
 * Processo de pagamento do UAU (ProcessoPagamento/GerarProcesso e
 * ConsultarProcessos). Só os campos usados para guardar o número e para
 * reconhecer um título já gerado (E5 fatia 6, D6.6).
 */
final readonly class ProcessoUau
{
    use LeCamposUau;

    /** @param  list<array{valor: float, vencimento: ?CarbonImmutable}>  $parcelas */
    public function __construct(
        public int $numero,
        public ?int $empresa,
        public ?string $obra,
        public ?int $fornecedor,
        public array $parcelas = [],
    ) {
    }

    public static function fromArray(array $uau): self
    {
        return new self(
            numero: self::obrigatorio(self::inteiro($uau, 'NumeroProcesso'), 'NumeroProcesso'),
            empresa: self::inteiro($uau, 'Empresa'),
            obra: self::texto($uau, 'Obra'),
            fornecedor: self::inteiro($uau, 'CodigoFornecedor'),
            parcelas: array_map(fn (array $p) => [
                'valor' => round((float) (self::texto($p, 'Valor') ?? 0), 2),
                'vencimento' => self::data($p, 'DataVencimento'),
            ], self::lista($uau, 'Parcelas')),
        );
    }

    /** Mesmo fornecedor e uma parcela com o mesmo valor e vencimento (D6.6). */
    public function correspondeA(int $fornecedor, float $valor, CarbonImmutable $vencimento): bool
    {
        if ($this->fornecedor !== $fornecedor) {
            return false;
        }

        foreach ($this->parcelas as $parcela) {
            if (abs($parcela['valor'] - round($valor, 2)) < 0.005 && $parcela['vencimento']?->isSameDay($vencimento)) {
                return true;
            }
        }

        return false;
    }
}
