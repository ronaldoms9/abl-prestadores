<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Centros de custo do colaborador (E1 fatia 7d): obras de qualquer empresa, com
 * percentual e vigência. A linha sem obra é a parte "Fora do UAU", com descrição
 * opcional; as linhas de cada vigência somam 100.
 *
 * A tabela já existe onde a E4 (fatia 10) rodou antes: lá só a obra passa a
 * aceitar nulo e entra a descrição. Quem já tem obra ganha 100% nela, desde a
 * admissão ou, sem ela, desde o cadastro.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('colaborador_obras')) {
            Schema::create('colaborador_obras', function (Blueprint $table) {
                $table->id();
                $table->foreignId('colaborador_id')->constrained('colaboradores')->cascadeOnDelete();
                $table->foreignId('obra_id')->nullable()->constrained('obras')->restrictOnDelete();
                $table->decimal('percentual', 5, 2);
                $table->string('descricao')->nullable();
                $table->date('inicio');
                $table->date('fim')->nullable();
                $table->auditoria();
                $table->index(['colaborador_id', 'fim']);
                $table->index(['obra_id', 'fim']);
            });
        } else {
            Schema::table('colaborador_obras', function (Blueprint $table) {
                $table->foreignId('obra_id')->nullable()->change();
                if (! Schema::hasColumn('colaborador_obras', 'descricao')) {
                    $table->string('descricao')->nullable()->after('percentual');
                }
            });
        }

        $agora = now();

        DB::table('colaboradores')->whereNotNull('obra_id')->whereNull('deleted_at')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('colaborador_obras')->whereColumn('colaborador_obras.colaborador_id', 'colaboradores.id'))
            ->select(['id', 'obra_id', 'data_admissao', 'created_at'])->orderBy('id')
            ->each(function ($c) use ($agora) {
                DB::table('colaborador_obras')->insert([
                    'colaborador_id' => $c->id, 'obra_id' => $c->obra_id, 'percentual' => 100,
                    'inicio' => $c->data_admissao ?? substr((string) ($c->created_at ?? $agora), 0, 10), 'fim' => null,
                    'created_at' => $agora, 'updated_at' => $agora,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('colaborador_obras');
    }
};
