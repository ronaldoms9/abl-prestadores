<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chaves_pix', function (Blueprint $table) {
            $table->id();
            $table->morphs('pessoa');
            $table->string('tipo', 20);
            $table->string('chave', 140);
            $table->boolean('principal')->default(false);
            $table->boolean('ativo')->default(true);
            $table->auditoria();
        });

        // Transfere chaves PIX já cadastradas em dados_bancarios para chaves_pix.
        $existentes = DB::table('dados_bancarios')
            ->whereNotNull('chave_pix')
            ->where('chave_pix', '!=', '')
            ->get();

        foreach ($existentes as $conta) {
            DB::table('chaves_pix')->insert([
                'pessoa_type' => $conta->pessoa_type,
                'pessoa_id' => $conta->pessoa_id,
                'tipo' => $conta->tipo_chave_pix ?: 'aleatoria',
                'chave' => $conta->chave_pix,
                'principal' => (bool) $conta->principal,
                'ativo' => true,
                'created_by' => $conta->created_by,
                'updated_by' => $conta->updated_by,
                'created_at' => $conta->created_at,
                'updated_at' => $conta->updated_at,
                'deleted_at' => $conta->deleted_at,
            ]);
        }

        // Converte tipo "pagamento" (inexistente no UAU) para "corrente".
        DB::table('dados_bancarios')->where('tipo', 'pagamento')->update(['tipo' => 'corrente']);

        Schema::table('dados_bancarios', function (Blueprint $table) {
            $table->dropColumn(['tipo_chave_pix', 'chave_pix']);
        });
    }

    public function down(): void
    {
        Schema::table('dados_bancarios', function (Blueprint $table) {
            $table->string('tipo_chave_pix', 20)->nullable()->after('tipo');
            $table->string('chave_pix')->nullable()->after('tipo_chave_pix');
        });

        Schema::dropIfExists('chaves_pix');
    }
};
