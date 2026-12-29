<?php

namespace Tests\Feature\Obras;

use App\Models\Empresa;
use App\Models\Feriado;
use App\Models\Obra;
use App\Models\UauMapeamento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Seleções de obra das entregas 4 a 6: só as em uso, com o código do UAU (E1 fatia 7h). */
class SelecoesEmUsoTest extends TestCase
{
    use RefreshDatabase;

    public static function telas(): array
    {
        return [
            'feriado' => ['feriado.form', [], 'feriado-gerir'],
            'calendário de férias' => ['ferias.calendario', [], 'ferias-list'],
            'notas' => ['nota.index', [], 'nota-list'],
            'relatório' => ['relatorio.show', ['custo-por-obra'], 'fechamento-list'],
            'de-para' => ['uau-depara.index', [], 'uau-depara-editar'],
        ];
    }

    #[DataProvider('telas')]
    public function test_mostra_so_as_obras_em_uso_com_o_codigo(string $rota, array $parametros, string $permissao): void
    {
        Obra::factory()->create(['uau_codigo' => 'AUR01', 'descricao' => 'Aurora']);
        Obra::factory()->foraDeUso()->create(['uau_codigo' => 'BOR01', 'descricao' => 'Boreal']);

        // No SQLite, uma coluna que não existe vira texto: o código na tela prova que a coluna é a certa.
        $this->actingAs($this->usuarioCom($permissao))->get(route($rota, $parametros))
            ->assertOk()->assertSee('AUR01 · Aurora')->assertDontSee('Boreal');
    }

    public function test_feriado_e_depara_recusam_obra_fora_de_uso_e_o_feriado_mantem_a_que_tem(): void
    {
        $obra = Obra::factory()->foraDeUso()->create(['descricao' => 'Boreal']);
        $dados = ['data' => '2026-10-24', 'descricao' => 'Aniversário', 'abrangencia' => 'municipal', 'obra_id' => $obra->id];
        $this->actingAs($this->usuarioCom('feriado-list', 'feriado-gerir', 'uau-depara-editar'));

        $this->postJson(route('feriado.store'), $dados)->assertStatus(422);
        $this->postJson(route('uau-depara.store'), ['tipo' => 'titulo-cap', 'chave_local' => (string) $obra->id, 'codigo_uau' => '1'])->assertStatus(422);

        $feriado = Feriado::factory()->create($dados);
        $this->get(route('feriado.form', $feriado->id))->assertOk()->assertSee('Boreal');
        $this->postJson(route('feriado.store', $feriado->id), $dados)->assertOk();
    }

    public function test_migration_marca_as_obras_de_feriados_e_do_depara(): void
    {
        [$doFeriado, $doDepara, $solta] = Obra::factory()->count(3)->foraDeUso()->create()->all();
        Empresa::query()->update(['em_uso' => false]);
        Feriado::factory()->create(['abrangencia' => 'municipal', 'obra_id' => $doFeriado->id]);
        UauMapeamento::create(['tipo' => 'titulo-cap', 'chave_local' => (string) $doDepara->id, 'codigo_uau' => '1']);
        UauMapeamento::create(['tipo' => 'titulo-cap', 'chave_local' => '*', 'codigo_uau' => '2']);

        (require database_path('migrations/2026_12_29_100002_marcar_em_uso_obras_de_feriados_e_depara.php'))->up();

        $this->assertEqualsCanonicalizing([$doFeriado->id, $doDepara->id], Obra::emUso()->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$doFeriado->empresa_id, $doDepara->empresa_id], Empresa::emUso()->pluck('id')->all());
        $this->assertFalse($solta->fresh()->em_uso);
    }
}
