<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fatia 6b: a sincronização guarda se foi completa ou só das pessoas alteradas, e desde quando. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sincronizacoes', function (Blueprint $table) {
            $table->string('modo', 10)->default('completa')->after('origem');
            $table->date('alteradas_desde')->nullable()->after('modo');
            $table->index(['modo', 'status', 'iniciada_em']);
        });
    }

    public function down(): void
    {
        Schema::table('sincronizacoes', function (Blueprint $table) {
            $table->dropIndex(['modo', 'status', 'iniciada_em']);
            $table->dropColumn(['modo', 'alteradas_desde']);
        });
    }
};
