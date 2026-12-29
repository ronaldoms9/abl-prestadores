<?php

namespace Tests\Feature\Cadastros;

use App\Actions\Cadastros\DefinirCentrosDeCusto;
use App\Models\Colaborador;
use App\Models\ColaboradorObra;
use App\Models\Empresa;
use App\Models\Obra;
use App\Models\PessoaJuridica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Centros de custo do colaborador (E1 fatia 7d). */
class CentrosDeCustoTest extends TestCase
{
    use RefreshDatabase;

    private Colaborador $colaborador;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-15 10:00'));
        $this->colaborador = Colaborador::factory()->create(['empresa_id' => Empresa::factory()->create()->id]);
    }

    private function rh()
    {
        return $this->usuarioCom('colaborador-list', 'colaborador-edit');
    }

    private function enviar(array $obras, string $inicio = '2027-03-15', ?PessoaJuridica $empresa = null)
    {
        return $this->actingAs($this->rh())->postJson(route('colaborador.centros-de-custo.store', $this->colaborador->id), array_filter([
            'inicio' => $inicio,
            'obras' => array_map(fn ($o) => ['obra_id' => $o[0]->id, 'percentual' => $o[1]], $obras),
            'empresa_fora_uau_id' => $empresa?->id,
        ], fn ($v) => $v !== null));
    }

    /** @return array<int, array{0: ?int, 1: string, 2: ?int}> */
    private function vigentes(): array
    {
        return $this->colaborador->centrosDeCusto()->vigentesEm(now())->orderBy('id')->get()
            ->map(fn (ColaboradorObra $l) => [$l->obra_id, $l->percentual, $l->pessoa_juridica_id])->all();
    }

    public function test_obras_de_empresas_diferentes_somando_100(): void
    {
        $aurora = Obra::factory()->create();
        $boreal = Obra::factory()->create();
        $this->assertNotSame($aurora->empresa_id, $boreal->empresa_id);

        $this->enviar([[$aurora, '60'], [$boreal, '40']])->assertOk();

        $this->assertSame([[$aurora->id, '60.00', null], [$boreal->id, '40.00', null]], $this->vigentes());
        $this->assertSame($aurora->id, $this->colaborador->fresh()->obra_id);
        $this->assertTrue(Activity::where('event', 'colaborador-centros-de-custo-alterados')->exists());
    }

    public function test_soma_menor_que_100_cria_a_parte_fora_do_uau_com_a_empresa(): void
    {
        $aurora = Obra::factory()->create();
        $boreal = Obra::factory()->create();
        $spe = PessoaJuridica::factory()->create(['razao_social' => 'SPE Jardins Ltda']);

        $this->enviar([[$aurora, '50'], [$boreal, '30,5']], empresa: $spe)->assertOk();

        $this->assertSame([
            [$aurora->id, '50.00', null],
            [$boreal->id, '30.50', null],
            [null, '19.50', $spe->id],
        ], $this->vigentes());

        $auditoria = Activity::where('event', 'colaborador-centros-de-custo-alterados')->sole();
        $this->assertStringContainsString('19.50% (SPE Jardins Ltda)', json_encode($auditoria->properties, JSON_UNESCAPED_UNICODE));
    }

    public function test_empresa_fora_do_uau_e_obrigatoria_ativa_e_cadastrada_no_uau(): void
    {
        $obra = Obra::factory()->create();
        $recusa = fn (?PessoaJuridica $pj, string $trecho) => $this->enviar([[$obra, '70']], empresa: $pj)
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, $trecho));

        $recusa(null, 'Escolha a empresa');
        $recusa(PessoaJuridica::factory()->inativo()->create(), 'inativa');
        $recusa(PessoaJuridica::factory()->semCodigoUau()->create(), 'não está cadastrada no UAU');
        $excluida = PessoaJuridica::factory()->create();
        $excluida->delete();
        $recusa($excluida, 'não encontrada');

        $this->assertSame(0, ColaboradorObra::count());
    }

    public function test_com_100_por_cento_a_empresa_enviada_e_ignorada(): void
    {
        $obra = Obra::factory()->create();

        $this->enviar([[$obra, '100']], empresa: PessoaJuridica::factory()->create())->assertOk();

        $this->assertSame([[$obra->id, '100.00', null]], $this->vigentes());
    }

    public function test_detalhe_e_historico_mostram_a_empresa_mesmo_inativa_mas_pedem_outra_no_rateio_novo(): void
    {
        $obra = Obra::factory()->create();
        $antiga = PessoaJuridica::factory()->create(['razao_social' => 'SPE Antiga Ltda']);
        $atual = PessoaJuridica::factory()->create(['razao_social' => 'SPE Atual Ltda']);
        $this->enviar([[$obra, '70']], '2027-03-01', $antiga)->assertOk();
        $this->enviar([[$obra, '60']], '2027-03-10', $atual)->assertOk();
        $abrir = fn () => $this->actingAs($this->rh())->get(route('colaborador.show', $this->colaborador->id))->assertOk()
            ->assertSee('Fora do UAU (SPE Atual Ltda)')->assertSee('Fora do UAU (SPE Antiga Ltda): 30,00%');

        $abrir()->assertSee('name="empresa_fora_uau_id" value="'.$atual->id.'"', false);

        $atual->update(['ativo' => false]);
        $abrir()->assertSee('name="empresa_fora_uau_id" value=""', false);
    }

    public function test_rateio_antigo_continua_com_a_descricao_e_exige_a_empresa_na_proxima_alteracao(): void
    {
        $obra = Obra::factory()->create();
        foreach ([[$obra->id, 80, null], [null, 20, 'Obra Jardins, SPE X']] as [$obraId, $percentual, $descricao]) {
            ColaboradorObra::create(['colaborador_id' => $this->colaborador->id, 'obra_id' => $obraId, 'percentual' => $percentual, 'descricao' => $descricao, 'inicio' => '2027-03-01']);
        }

        $this->actingAs($this->rh())->get(route('colaborador.show', $this->colaborador->id))->assertOk()
            ->assertSee('Fora do UAU (Obra Jardins, SPE X)')->assertSee('Informado antes: Obra Jardins, SPE X.');

        $this->enviar([[$obra, '80']])->assertStatus(422);
        $this->enviar([[$obra, '80']], empresa: PessoaJuridica::factory()->create())->assertOk();
        $this->assertSame('Obra Jardins, SPE X', ColaboradorObra::whereDate('inicio', '2027-03-01')->whereNull('obra_id')->sole()->descricao);
    }

    public function test_obra_principal_e_a_de_maior_percentual_entre_as_obras_mesmo_com_fora_do_uau_maior(): void
    {
        $aurora = Obra::factory()->create();
        $boreal = Obra::factory()->create();

        $empresa = PessoaJuridica::factory()->create();
        $this->enviar([[$aurora, '20'], [$boreal, '10']], empresa: $empresa)->assertOk();
        $this->assertSame($aurora->id, $this->colaborador->fresh()->obra_id);

        $this->enviar([[$aurora, '25'], [$boreal, '25']], empresa: $empresa)->assertOk();
        $this->assertSame($aurora->id, $this->colaborador->fresh()->obra_id, 'Empate: a primeira informada.');
    }

    public function test_recusas(): void
    {
        $aurora = Obra::factory()->create();
        $boreal = Obra::factory()->create();
        $inativa = Obra::factory()->create(['ativo' => false]);

        $this->enviar([[$aurora, '60'], [$boreal, '50']])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'passa de 100'));
        $this->enviar([[$aurora, '50'], [$aurora, '50']])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'repetida'));
        $this->enviar([[$aurora, '0']])->assertStatus(422);
        $this->enviar([[$aurora, '100.01']])->assertStatus(422);
        $this->enviar([[$inativa, '100']])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'inativa'));
        $this->enviar([])->assertStatus(422);

        $this->assertSame(0, ColaboradorObra::count());
    }

    public function test_alteracao_encerra_o_rateio_na_vespera_e_mantem_o_historico(): void
    {
        $aurora = Obra::factory()->create();
        $boreal = Obra::factory()->create();
        $this->enviar([[$aurora, '60'], [$boreal, '40']], '2027-03-01')->assertOk();

        $this->enviar([[$boreal, '100']], '2027-03-10')->assertOk();

        $antigas = ColaboradorObra::whereDate('inicio', '2027-03-01')->get();
        $this->assertCount(2, $antigas);
        $this->assertTrue($antigas->every(fn ($l) => $l->fim->toDateString() === '2027-03-10'));
        $this->assertSame([[$boreal->id, '100.00', null]], $this->vigentes());
        $this->assertSame($boreal->id, $this->colaborador->fresh()->obra_id);

        $this->assertSame(2, ColaboradorObra::query()->where('colaborador_id', $this->colaborador->id)
            ->vigentesEm('2027-03-09')->count(), 'Em 09/03 ainda valia o 60/40.');
    }

    public function test_mesma_data_do_rateio_vigente_substitui_e_data_anterior_e_recusada(): void
    {
        $aurora = Obra::factory()->create();
        $boreal = Obra::factory()->create();
        $this->enviar([[$aurora, '100']], '2027-03-10')->assertOk();

        $this->enviar([[$boreal, '100']], '2027-03-10')->assertOk();
        $this->assertSame([[$boreal->id, '100.00', null]], $this->vigentes());
        $this->assertSame(1, ColaboradorObra::count(), 'A linha substituída fica só como excluída.');

        $this->enviar([[$aurora, '100']], '2027-03-09')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'rateio vigente'));
    }

    public function test_nao_comeca_antes_da_admissao(): void
    {
        $this->colaborador->forceFill(['data_admissao' => '2027-03-05'])->save();

        $this->enviar([[Obra::factory()->create(), '100']], '2027-03-04')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'admissão'));
    }

    public function test_data_futura_so_troca_a_obra_principal_quando_chegar_o_dia(): void
    {
        $aurora = Obra::factory()->create();
        $boreal = Obra::factory()->create();
        $this->enviar([[$aurora, '100']])->assertOk();

        $this->enviar([[$boreal, '100']], '2027-04-01')->assertOk();
        $this->assertSame($aurora->id, $this->colaborador->fresh()->obra_id);

        $this->travelTo(Carbon::parse('2027-04-01 00:10'));
        $this->artisan('colaboradores:atualizar-obra-principal')->assertSuccessful();
        $this->assertSame($boreal->id, $this->colaborador->fresh()->obra_id);
    }

    public function test_obra_que_fica_inativa_continua_no_rateio_vigente_com_aviso(): void
    {
        $aurora = Obra::factory()->create(['descricao' => 'Residencial Aurora']);
        $empresa = PessoaJuridica::factory()->create();
        $this->enviar([[$aurora, '70']], empresa: $empresa)->assertOk();
        $aurora->update(['ativo' => false]);

        $this->assertSame([[$aurora->id, '70.00', null], [null, '30.00', $empresa->id]], $this->vigentes());

        $this->actingAs($this->rh())->get(route('colaborador.show', $this->colaborador->id))
            ->assertOk()->assertSee('Residencial Aurora')->assertSee('obra inativa')->assertSee('Fora do UAU');
    }

    public function test_admissao_anterior_puxa_o_inicio_do_primeiro_rateio(): void
    {
        $this->enviar([[Obra::factory()->create(), '100']], '2027-03-15')->assertOk();

        $this->colaborador->fresh()->update(['data_admissao' => '2027-03-01']);

        $this->assertSame('2027-03-01', ColaboradorObra::sole()->inicio->toDateString());
    }

    public function test_so_quem_edita_colaborador_altera_o_rateio(): void
    {
        $this->actingAs($this->usuarioCom('colaborador-list', 'equipe-gerir', 'integracao-list'))
            ->postJson(route('colaborador.centros-de-custo.store', $this->colaborador->id), ['inicio' => '2027-03-15', 'obras' => [['obra_id' => Obra::factory()->create()->id, 'percentual' => 100]]])
            ->assertForbidden();

        $this->assertSame(0, ColaboradorObra::count());
    }

    public function test_detalhe_mostra_o_botao_so_para_quem_edita(): void
    {
        $this->actingAs($this->rh())->get(route('colaborador.show', $this->colaborador->id))->assertSee('Alterar rateio');
        $this->actingAs($this->usuarioCom('colaborador-list'))->get(route('colaborador.show', $this->colaborador->id))->assertDontSee('Alterar rateio');
    }

    public function test_lista_mostra_a_obra_principal_e_quantas_obras_a_mais(): void
    {
        $aurora = Obra::factory()->create(['descricao' => 'Aurora']);
        $this->enviar([[$aurora, '50'], [Obra::factory()->create(), '30'], [Obra::factory()->create(), '10']], empresa: PessoaJuridica::factory()->create())->assertOk();

        $linha = $this->actingAs($this->rh())
            ->getJson(route('colaborador.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data.0');

        $this->assertSame('Aurora (+2)', $linha['obra']);
    }

    public function test_formulario_de_edicao_bloqueia_o_centro_inicial_quando_ja_ha_rateio(): void
    {
        $this->enviar([[Obra::factory()->create(), '100']])->assertOk();

        $this->actingAs($this->usuarioCom('colaborador-edit'))->get(route('colaborador.form', $this->colaborador->id))
            ->assertOk()->assertSee('Para mudar, use')->assertDontSee('name="obra_id"', false);

        // Mesmo enviando outra obra pelo formulário, o rateio não muda por ali.
        $outra = Obra::factory()->create();
        $this->postJson(route('colaborador.store', $this->colaborador->id), [
            'pessoa_juridica_id' => $this->colaborador->pessoa_juridica_id, 'obra_id' => $outra->id,
        ])->assertOk();
        $this->assertNotSame($outra->id, $this->colaborador->fresh()->obra_id);
        $this->assertSame(1, ColaboradorObra::count());
    }

    public function test_migration_da_aos_colaboradores_atuais_100_por_cento_na_obra(): void
    {
        $obra = Obra::factory()->create();
        $comAdmissao = Colaborador::factory()->create(['obra_id' => $obra->id, 'data_admissao' => '2027-01-10']);
        $semAdmissao = Colaborador::factory()->create(['obra_id' => $obra->id]);
        DB::table('colaboradores')->where('id', $semAdmissao->id)->update(['created_at' => '2027-02-20 08:00:00']);
        ColaboradorObra::query()->forceDelete();

        $migracao = require database_path('migrations/2026_12_26_100001_create_colaborador_obras_table.php');
        $migracao->up();

        $this->assertSame('2027-01-10', ColaboradorObra::where('colaborador_id', $comAdmissao->id)->sole()->inicio->toDateString());
        $this->assertSame('2027-02-20', ColaboradorObra::where('colaborador_id', $semAdmissao->id)->sole()->inicio->toDateString());
        $this->assertSame(0, ColaboradorObra::where('colaborador_id', $this->colaborador->id)->count(), 'Sem obra, sem rateio.');
    }

    public function test_percentual_em_pontos_base(): void
    {
        $this->assertSame('33.33', DefinirCentrosDeCusto::percentual(3333));
    }
}
