<?php

namespace App\Actions\Cadastros;

use App\Models\Colaborador;
use App\Support\Competencias\CompetenciaFechada;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * As regras dos centros de custo são as da E1 (fatia 7d, DefinirCentrosDeCusto):
 * obras de qualquer empresa, soma até 100% com a parte "Fora do UAU". A E4 só
 * acrescenta que o rateio não começa num mês já fechado. O AppServiceProvider
 * entrega esta classe a quem pede DefinirCentrosDeCusto.
 */
class DefinirRateioObras extends DefinirCentrosDeCusto
{
    public function __construct(private readonly CompetenciaFechada $competencias)
    {
    }

    public function executar(Colaborador $colaborador, array $partes, CarbonInterface $inicio, ?string $descricaoForaDoUau = null): void
    {
        if ($this->competencias->fechada($inicio)) {
            throw ValidationException::withMessages(['obras' => 'O mês de '.$inicio->format('m/Y').' já foi fechado; o rateio só pode começar em um mês aberto.']);
        }

        parent::executar($colaborador, $partes, $inicio, $descricaoForaDoUau);
    }
}
