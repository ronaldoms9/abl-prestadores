<?php

namespace App\Actions\Titulos;

use App\Enums\StatusNota;
use App\Enums\StatusTituloPagar;
use App\Integrations\Uau\Jobs\EnviarTituloPagarUauJob;
use App\Models\Fechamento;
use App\Models\NotaFiscal;
use App\Models\TituloPagar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cria os títulos a pagar de uma nota aprovada (E5 fatia 6, D6.2 a D6.5) e
 * coloca o envio ao UAU na fila. Idempotente: se o fechamento já tem títulos,
 * devolve os que existem.
 */
class GerarTituloPagar
{
    /** @return Collection<int, TituloPagar> */
    public function executar(NotaFiscal $nota, ?CarbonInterface $hoje = null): Collection
    {
        $hoje = CarbonImmutable::parse($hoje ?? now())->startOfDay();

        return DB::transaction(function () use ($nota, $hoje) {
            $nota = NotaFiscal::query()->lockForUpdate()->findOrFail($nota->id);
            $nota->load(['fechamento.competencia', 'fechamento.rateios', 'fechamento.colaborador']);

            if ($nota->status !== StatusNota::Aprovada) {
                throw ValidationException::withMessages(['nota' => 'Só uma nota aprovada gera título a pagar.']);
            }

            $fechamento = $nota->fechamento;

            if (! $fechamento->competencia->status->imutavel()) {
                throw ValidationException::withMessages(['nota' => 'A competência da nota não está aprovada.']);
            }

            $existentes = TituloPagar::query()->where('fechamento_id', $fechamento->id)->get();

            if ($existentes->isNotEmpty()) {
                return $existentes;
            }

            $vencimento = self::vencimento($fechamento->competencia->ano_mes, $hoje);
            $titulos = collect(self::partes(self::valorTotal($nota), $fechamento))
                ->map(fn (array $parte) => TituloPagar::create([
                    'fechamento_id' => $fechamento->id,
                    'nota_fiscal_id' => $nota->id,
                    'obra_id' => $parte['obra_id'],
                    'valor' => $parte['valor'],
                    'vencimento' => $vencimento,
                    'status' => StatusTituloPagar::Pendente,
                    'chave_idempotencia' => 'titulo:'.$fechamento->competencia->ano_mes.':'.$fechamento->colaborador_id.':'.($parte['obra_id'] ?? 0),
                ]));

            $titulos->each(fn (TituloPagar $t) => EnviarTituloPagarUauJob::dispatch($t->id));

            return $titulos;
        });
    }

    /** Líquido da nota (ou bruto menos retenções); "bruto" pela configuração (D6.4). */
    public static function valorTotal(NotaFiscal $nota): float
    {
        $bruto = (float) $nota->valor_bruto;

        if (config('uau.titulo.valor') === 'bruto') {
            return round($bruto, 2);
        }

        return round($nota->valor_liquido !== null ? (float) $nota->valor_liquido : $bruto - (float) $nota->valor_retencoes, 2);
    }

    /**
     * Um título por obra do rateio, na proporção do total líquido de cada obra;
     * os centavos que sobram vão para a última (D6.3, D6.4).
     *
     * @return list<array{obra_id: ?int, valor: float}>
     */
    public static function partes(float $total, Fechamento $fechamento): array
    {
        $pesos = config('uau.titulo.agrupamento') === 'unico'
            ? collect()
            : $fechamento->rateios
                ->groupBy('obra_id')
                ->map(fn ($linhas) => [
                    'liquido' => (float) $linhas->sum('total_liquido'),
                    'percentual' => (float) $linhas->sum('percentual'),
                ])
                ->filter(fn ($p) => $p['liquido'] > 0 || $p['percentual'] > 0);

        if ($pesos->count() <= 1) {
            $obra = $pesos->keys()->first() ?? $fechamento->colaborador?->obra_id;

            return [['obra_id' => $obra === null ? null : (int) $obra, 'valor' => round($total, 2)]];
        }

        $campo = $pesos->sum('liquido') > 0 ? 'liquido' : 'percentual';
        $soma = $pesos->sum($campo);
        $partes = [];
        $restante = round($total, 2);
        $obras = $pesos->keys()->values();

        foreach ($obras as $i => $obra) {
            $valor = $i === $obras->count() - 1 ? $restante : round($total * $pesos[$obra][$campo] / $soma, 2);
            $restante = round($restante - $valor, 2);
            $partes[] = ['obra_id' => (int) $obra, 'valor' => $valor];
        }

        return $partes;
    }

    /**
     * Dia configurado do mês seguinte à competência; se já passou, o próximo
     * dia útil (seg a sex) depois de hoje (D6.5).
     */
    public static function vencimento(string $anoMes, CarbonInterface $hoje): CarbonImmutable
    {
        $mes = CarbonImmutable::createFromFormat('!Y-m', $anoMes)->addMonthNoOverflow();
        $dia = max(1, min((int) config('uau.titulo.dia_vencimento', 5), $mes->daysInMonth));
        $data = $mes->setDay($dia);
        $hoje = CarbonImmutable::parse($hoje)->startOfDay();

        if ($data->gte($hoje)) {
            return $data;
        }

        $data = $hoje->addDay();

        while ($data->isWeekend()) {
            $data = $data->addDay();
        }

        return $data;
    }
}
