<?php

namespace App\Actions\Cadastros;

use App\Actions\Uau\Upsert;
use App\Enums\StatusColaborador;
use App\Integrations\Uau\Data\ObraUau;
use App\Integrations\Uau\Mappers\ObraMapper;
use App\Models\Colaborador;
use App\Models\ColaboradorObra;
use App\Models\Empresa;
use App\Models\Obra;
use App\Support\Auditoria;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Coloca obras de uma empresa em uso no sistema, ou tira (E1 fatia 7h).
 *
 * - Só de empresa em uso (D7h.5). Usar grava na hora os dados da lista do UAU.
 * - Obra com colaborador aberto, ou no rateio vigente ou futuro dele, não sai de
 *   uso (D7h.6). Num pedido com várias, as livres saem e as outras são devolvidas.
 */
class DefinirObrasEmUso
{
    /**
     * @param  list<string>  $codigos
     * @return list<string> Descrições das obras que continuam em uso por terem colaborador.
     *
     * @throws ValidationException
     */
    public function executar(int $empresaCodigo, array $codigos, bool $emUso): array
    {
        return DB::transaction(function () use ($empresaCodigo, $codigos, $emUso) {
            $empresa = Empresa::where('uau_codigo', $empresaCodigo)->emUso()->lockForUpdate()->first()
                ?? throw self::erro('Escolha primeiro a empresa. Só as obras de empresas em uso podem ser marcadas.');

            if ($emUso) {
                $this->usar($empresa, $codigos);

                return [];
            }

            return $this->deixarDeUsar($empresa, $codigos);
        });
    }

    /** @param  list<string>  $codigos */
    private function usar(Empresa $empresa, array $codigos): void
    {
        $lista = CatalogoUau::obras((int) $empresa->uau_codigo)
            ?? throw self::erro('A lista do UAU expirou. Clique em "Atualizar lista" e escolha de novo.');
        $obrasUau = array_filter($lista, fn (ObraUau $o) => in_array($o->codigo, $codigos, true));

        if (count($obrasUau) !== count(array_unique($codigos))) {
            throw self::erro('Há obra que não está na lista de obras ativas do UAU. Atualize a lista e escolha de novo.');
        }

        $locais = Obra::withTrashed()->where('empresa_id', $empresa->id)->get()->keyBy('uau_codigo');
        $novas = [];

        foreach ($obrasUau as $obraUau) {
            $obra = $locais->get($obraUau->codigo) ?? new Obra();

            if (! $obra->exists || ! $obra->em_uso || $obra->trashed()) {
                $novas[] = $obraUau->descricao;
            }

            $obra->em_uso = true;
            Upsert::gravar($obra, ObraMapper::atributos($obraUau, $empresa));
        }

        if ($novas !== []) {
            Auditoria::registrar('obras-em-uso', $empresa, ['obras' => $novas]);
        }
    }

    /**
     * @param  list<string>  $codigos
     * @return list<string>
     */
    private function deixarDeUsar(Empresa $empresa, array $codigos): array
    {
        $obras = $empresa->obras()->emUso()->whereIn('uau_codigo', $codigos)->get();
        $comColaborador = self::comColaborador($obras->modelKeys());
        [$ocupadas, $livres] = $obras->partition(fn (Obra $o) => in_array($o->id, $comColaborador, true));

        if ($livres->isNotEmpty()) {
            $livres->each->update(['em_uso' => false]);
            Auditoria::registrar('obras-fora-de-uso', $empresa, ['obras' => $livres->pluck('descricao')->all()]);
        }

        return $ocupadas->pluck('descricao')->values()->all();
    }

    /**
     * Das obras dadas, as que têm colaborador aberto como obra principal ou no
     * rateio vigente ou futuro.
     *
     * @param  list<int>  $obraIds
     * @return list<int>
     */
    public static function comColaborador(array $obraIds): array
    {
        $abertos = Colaborador::whereIn('status', StatusColaborador::abertos());

        return (clone $abertos)->whereIn('obra_id', $obraIds)->pluck('obra_id')
            ->merge(ColaboradorObra::whereIn('obra_id', $obraIds)
                ->whereIn('colaborador_id', (clone $abertos)->select('id'))
                ->where(fn ($q) => $q->whereNull('fim')->orWhereDate('fim', '>', now()->toDateString()))
                ->pluck('obra_id'))
            ->unique()->values()->all();
    }

    private static function erro(string $mensagem): ValidationException
    {
        return ValidationException::withMessages(['obras' => $mensagem]);
    }
}
