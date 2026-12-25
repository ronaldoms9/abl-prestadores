<?php

namespace Tests\Feature\Cadastros;

use App\Enums\StatusImportacao;
use App\Models\ImportacaoPessoa;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Models\User;
use App\View\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Fatia 7b: tela única de pessoas físicas e jurídicas, com a carga por planilha. */
class PessoaTelaTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usuario = $this->usuarioCom('pessoa-list');
    }

    public function test_lista_junta_pf_e_pj_em_ordem_de_nome(): void
    {
        PessoaFisica::factory()->create(['nome' => 'Bruno Costa', 'cpf' => '52998224725']);
        PessoaJuridica::factory()->create(['razao_social' => 'Alfa Serviços Ltda', 'nome_fantasia' => 'Construalfa', 'cnpj' => '27543198000106']);
        PessoaFisica::factory()->create(['nome' => 'Carla Dias'])->delete();

        $linhas = $this->linhas([]);

        $this->assertSame(['Jurídica', 'Física'], array_column($linhas, 'tipo'));
        $this->assertSame(['27.543.198/0001-06', '529.982.247-25'], array_column($linhas, 'documento'));
        $this->assertSame('Alfa Serviços Ltda<div class="text-muted small">Construalfa</div>', $linhas[0]['nome']);
        $this->assertStringContainsString(route('pessoa-juridica.show', PessoaJuridica::sole()->id), $linhas[0]['action']);
        $this->assertStringContainsString(route('pessoa-fisica.show', PessoaFisica::sole()->id), $linhas[1]['action']);
    }

    public function test_filtro_de_tipo_e_busca_nas_duas_tabelas(): void
    {
        PessoaFisica::factory()->create(['nome' => 'Mariana Alves', 'cpf' => '52998224725']);
        PessoaJuridica::factory()->create(['razao_social' => 'MAR Engenharia Ltda', 'nome_fantasia' => 'Mariana Obras', 'cnpj' => '27543198000106']);

        $this->assertSame(['Física'], array_column($this->linhas(['tipo' => 'pf']), 'tipo'));
        $this->assertSame(['Jurídica'], array_column($this->linhas(['tipo' => 'pj']), 'tipo'));
        // "mariana" está no nome da PF e no nome fantasia da PJ.
        $this->assertCount(2, $this->linhas(['busca' => 'mariana']));
        $this->assertSame(['Jurídica'], array_column($this->linhas(['busca' => '27.543']), 'tipo'));
        $this->assertSame(['Física'], array_column($this->linhas(['busca' => '529.982.247-25']), 'tipo'));
        $this->assertSame([], $this->linhas(['busca' => '100%']));
    }

    public function test_situacao_vale_para_as_duas_tabelas(): void
    {
        PessoaFisica::factory()->inativo()->create(['nome' => 'PF inativa']);
        PessoaJuridica::factory()->create(['razao_social' => 'PJ ativa', 'nome_fantasia' => null]);

        $this->assertSame(['PJ ativa'], array_column($this->linhas([]), 'nome'));
        $this->assertSame(['PF inativa'], array_column($this->linhas(['situacao' => 'inativos']), 'nome'));
        $this->assertCount(2, $this->linhas(['situacao' => 'todos']));
    }

    public function test_so_consulta_nao_ve_botoes_nem_o_modal(): void
    {
        $this->actingAs($this->usuario)
            ->get(route('pessoa.index'))
            ->assertOk()
            ->assertDontSee('Nova pessoa física')
            ->assertDontSee('id="abrir-planilha"', false)
            ->assertDontSee('id="modal-planilha"', false);
    }

    public function test_botoes_e_modal_com_as_ultimas_cargas_para_quem_pode(): void
    {
        $usuario = $this->usuarioCom('pessoa-list', 'pessoa-create', 'pessoa-importar');
        ImportacaoPessoa::factory()->create(['nome_original' => 'prestadores-dezembro.xlsx', 'status' => StatusImportacao::Falhou, 'erro' => 'UAU fora do ar.']);

        $this->actingAs($usuario)
            ->get(route('pessoa.index', ['tipo' => 'pj']))
            ->assertOk()
            ->assertSee('Nova pessoa física')
            ->assertSee('Nova pessoa jurídica')
            // Sem a busca no UAU (E2), o botão vai direto ao formulário.
            ->assertSee(\Illuminate\Support\Facades\Route::has('busca-uau.form') ? route('busca-uau.form', 'pessoa-fisica') : route('pessoa-fisica.form'), false)
            ->assertSee('id="abrir-planilha"', false)
            ->assertSee('id="modal-planilha"', false)
            ->assertSee('prestadores-dezembro.xlsx')
            ->assertSee('Falhou')
            ->assertSee(route('importacao-pessoa.index'))
            ->assertSee('<option value="pj" selected>', false);
    }

    public function test_planilha_recusada_volta_para_a_tela_com_o_modal_aberto(): void
    {
        Storage::fake('local');
        $usuario = $this->usuarioCom('pessoa-list', 'pessoa-importar');
        $arquivo = UploadedFile::fake()->createWithContent('prestadores.csv', "documento\n52998224725\n");

        $this->actingAs($usuario)
            ->from(route('pessoa.index'))
            ->post(route('importacao-pessoa.store'), ['arquivo' => $arquivo])
            ->assertRedirect(route('pessoa.index'))
            ->assertSessionHasErrors('arquivo');

        $this->get(route('pessoa.index'))
            ->assertOk()
            ->assertSee('A primeira linha precisa ter as colunas cpf e cnpj')
            ->assertSee("$('#modal-planilha').modal('show')", false);
    }

    public function test_enderecos_antigos_levam_a_tela_unica(): void
    {
        $this->actingAs($this->usuario)->get(route('pessoa-juridica.index'))->assertRedirect('/pessoas?tipo=pj');
        $this->get(route('pessoa-fisica.index'))->assertRedirect('/pessoas?tipo=pf');
    }

    public function test_menu_tem_um_item_pessoas_ativo_nas_telas_de_pf_pj_e_cargas(): void
    {
        $usuario = $this->usuarioCom('pessoa-list', 'pessoa-importar');
        $titulos = array_column(Menu::fromConfig()->itensVisiveis($usuario), 'titulo');

        $this->assertContains('Pessoas', $titulos);
        $this->assertNotContains('Pessoas físicas', $titulos);
        $this->assertNotContains('Carregar planilha', $titulos);

        $carga = ImportacaoPessoa::factory()->create();
        $this->actingAs($usuario)->get(route('importacao-pessoa.show', $carga->id))->assertOk();
        $pessoas = collect(Menu::fromConfig()->itensVisiveis($usuario))->firstWhere('titulo', 'Pessoas');
        $this->assertTrue($pessoas['ativo']);
        $this->assertSame(route('pessoa.index'), $pessoas['url']);
    }

    private function linhas(array $filtros): array
    {
        return $this->actingAs($this->usuario)
            ->getJson(route('pessoa.index', $filtros), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('data');
    }
}
