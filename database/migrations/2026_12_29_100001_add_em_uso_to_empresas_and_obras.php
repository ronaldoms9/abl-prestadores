<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Empresas e obras escolhidas para uso no sistema (E1 fatia 7h).
 *
 * Começam em uso as obras ligadas a colaboradores e rateios, as empresas dessas
 * obras e as empresas contratantes (D7h.8). O resto o administrador escolhe.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['empresas', 'obras'] as $tabela) {
            Schema::table($tabela, function (Blueprint $table) {
                $table->boolean('em_uso')->default(false)->after('ativo')->index();
            });
        }

        DB::table('obras')
            ->where(fn ($q) => $q
                ->whereIn('id', DB::table('colaboradores')->whereNull('deleted_at')->whereNotNull('obra_id')->select('obra_id'))
                ->orWhereIn('id', DB::table('colaborador_obras')->whereNull('deleted_at')->whereNotNull('obra_id')->select('obra_id')))
            ->update(['em_uso' => true]);

        DB::table('empresas')
            ->where(fn ($q) => $q
                ->whereIn('id', DB::table('colaboradores')->whereNull('deleted_at')->whereNotNull('empresa_id')->select('empresa_id'))
                ->orWhereIn('id', DB::table('obras')->where('em_uso', true)->select('empresa_id')))
            ->update(['em_uso' => true]);
    }

    public function down(): void
    {
        foreach (['empresas', 'obras'] as $tabela) {
            Schema::table($tabela, function (Blueprint $table) {
                $table->dropIndex(['em_uso']);
                $table->dropColumn('em_uso');
            });
        }
    }
};
