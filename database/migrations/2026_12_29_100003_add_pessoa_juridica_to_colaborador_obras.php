<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Empresa da parte "Fora do UAU" do rateio (E1 fatia 7i), preenchida só na linha
 * sem obra. Os rateios anteriores ficam sem ela e seguem com a `descricao`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('colaborador_obras', function (Blueprint $table) {
            $table->foreignId('pessoa_juridica_id')->nullable()->after('obra_id')->constrained('pessoas_juridicas')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('colaborador_obras', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pessoa_juridica_id');
        });
    }
};
