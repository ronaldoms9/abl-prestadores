<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Título no UAU (E5 fatia 6): um título por obra do rateio (D6.3) e a situação
 * do envio no próprio título (D6.8). A unicidade nova é criada antes de tirar
 * a antiga, para o MySQL manter um índice para a chave estrangeira.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('titulos_pagar', function (Blueprint $table) {
            $table->foreignId('obra_id')->nullable()->after('nota_fiscal_id')->constrained('obras')->restrictOnDelete();
            $table->text('uau_erro')->nullable()->after('status');
            $table->timestamp('uau_tentado_em')->nullable()->after('uau_erro');
            $table->timestamp('uau_enviado_em')->nullable()->after('uau_tentado_em');
            $table->unique(['fechamento_id', 'obra_id']);
            $table->index('status');
        });

        Schema::table('titulos_pagar', function (Blueprint $table) {
            $table->dropUnique(['fechamento_id']);
        });
    }

    public function down(): void
    {
        Schema::table('titulos_pagar', function (Blueprint $table) {
            $table->unique('fechamento_id');
        });

        Schema::table('titulos_pagar', function (Blueprint $table) {
            $table->dropUnique(['fechamento_id', 'obra_id']);
            $table->dropIndex(['status']);
            $table->dropConstrainedForeignId('obra_id');
            $table->dropColumn(['uau_erro', 'uau_tentado_em', 'uau_enviado_em']);
        });
    }
};
