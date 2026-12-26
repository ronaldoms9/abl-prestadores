<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Situação do envio da pessoa ao UAU (E2 fatia 4, D4.2): pendente, sincronizada,
 * erro ou conflito; o retrato dos campos na última sincronização, para detectar
 * mudança feita no UAU; e os dois lados de um conflito.
 */
return new class extends Migration
{
    private const TABELAS = ['pessoas_fisicas', 'pessoas_juridicas'];

    public function up(): void
    {
        foreach (self::TABELAS as $tabela) {
            Schema::table($tabela, function (Blueprint $table) {
                $table->string('uau_envio', 15)->nullable()->after('uau_alterado_em')->index();
                $table->text('uau_envio_erro')->nullable()->after('uau_envio');
                $table->json('uau_retrato')->nullable()->after('uau_envio_erro');
                $table->json('uau_conflito')->nullable()->after('uau_retrato');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABELAS as $tabela) {
            Schema::table($tabela, function (Blueprint $table) {
                $table->dropIndex(['uau_envio']);
                $table->dropColumn(['uau_envio', 'uau_envio_erro', 'uau_retrato', 'uau_conflito']);
            });
        }
    }
};
