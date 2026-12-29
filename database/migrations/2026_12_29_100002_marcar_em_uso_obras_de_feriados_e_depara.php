<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Completa a transição da E1 fatia 7h com o que só existe nas entregas 4 e 5:
 * começam em uso também as obras de feriados e do de-para do título a pagar, e
 * as empresas delas.
 */
return new class extends Migration
{
    public function up(): void
    {
        $obras = DB::table('feriados')->whereNull('deleted_at')->whereNotNull('obra_id')->pluck('obra_id')
            ->merge(DB::table('uau_mapeamentos')->whereNull('deleted_at')
                ->whereIn('tipo', ['titulo-insumo', 'titulo-unidade', 'titulo-cap', 'titulo-categoria'])->where('chave_local', '!=', '*')->pluck('chave_local'))
            ->map(fn ($id) => (int) $id)->unique()->values();

        DB::table('obras')->whereIn('id', $obras)->update(['em_uso' => true]);
        DB::table('empresas')
            ->whereIn('id', DB::table('obras')->whereIn('id', $obras)->select('empresa_id'))
            ->update(['em_uso' => true]);
    }

    public function down(): void
    {
        // A escolha não se desfaz: não há como saber o que já estava em uso.
    }
};
