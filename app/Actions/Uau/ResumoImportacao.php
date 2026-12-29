<?php

namespace App\Actions\Uau;

use Stringable;

/**
 * Contagem de uma importação de lista (empresas ou obras em uso), para o log da aplicação.
 *
 * - atualizadas: já existiam ativas e algum dado mudou (só sincronizado_em não conta);
 * - reativadas: estavam inativas ou excluídas e voltaram na lista;
 * - inativadas: ativas que não vieram na lista;
 */
final readonly class ResumoImportacao implements Stringable
{
    public function __construct(
        public int $atualizadas = 0,
        public int $reativadas = 0,
        public int $inativadas = 0,
    ) {
    }

    /** Ex.: "0 atualizadas, 1 inativada". */
    public function __toString(): string
    {
        $partes = [
            self::contar($this->atualizadas, 'atualizada'),
        ];

        if ($this->reativadas > 0) {
            $partes[] = self::contar($this->reativadas, 'reativada');
        }

        $partes[] = self::contar($this->inativadas, 'inativada');

        return implode(', ', $partes);
    }

    private static function contar(int $quantidade, string $palavra): string
    {
        return $quantidade.' '.$palavra.($quantidade === 1 ? '' : 's');
    }
}
