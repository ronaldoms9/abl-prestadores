<?php

namespace Tests\Feature\Models;

use App\Models\Colaborador;
use App\Models\ColaboradorObra;
use App\Models\Empresa;
use App\Models\Obra;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Empresas e obras em uso (E1 fatia 7h). */
class EmpresaObraEmUsoTest extends TestCase
{
    use RefreshDatabase;

    public function test_comeca_fora_de_uso_e_disponivel_e_em_uso_e_ativo(): void
    {
        $nova = Empresa::create(['uau_codigo' => 1, 'razao_social' => 'Nova'])->fresh();
        $this->assertFalse($nova->em_uso);

        $disponivel = Empresa::factory()->create();
        $inativa = Empresa::factory()->inativo()->create();

        $this->assertEqualsCanonicalizing([$disponivel->id, $inativa->id], Empresa::emUso()->pluck('id')->all());
        $this->assertSame([$disponivel->id], Empresa::disponiveis()->pluck('id')->all());
    }

    public function test_migration_marca_o_que_ja_e_usado(): void
    {
        $contratante = Empresa::factory()->create();
        $doColaborador = Obra::factory()->create();
        $doRateio = Obra::factory()->create();
        $solta = Obra::factory()->create();
        $colaborador = Colaborador::factory()->create(['empresa_id' => $contratante->id, 'obra_id' => $doColaborador->id]);
        ColaboradorObra::factory()->create(['colaborador_id' => $colaborador->id, 'obra_id' => $doRateio->id]);

        $migration = require database_path('migrations/2026_12_29_100001_add_em_uso_to_empresas_and_obras.php');
        $migration->down();
        $migration->up();

        $this->assertEqualsCanonicalizing([$doColaborador->id, $doRateio->id], Obra::emUso()->pluck('id')->all());
        $this->assertEqualsCanonicalizing(
            [$contratante->id, $doColaborador->empresa_id, $doRateio->empresa_id],
            Empresa::emUso()->pluck('id')->all(),
        );
        $this->assertFalse($solta->fresh()->em_uso);
    }
}
