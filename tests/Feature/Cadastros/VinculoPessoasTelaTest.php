<?php

namespace Tests\Feature\Cadastros;

use App\Actions\Cadastros\DefinirResponsavel;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Models\VinculoSugerido;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Campo único de vínculo no detalhe da PF e da PJ, seja qual for a origem (E1, fatia 7g). */
class VinculoPessoasTelaTest extends TestCase
{
    use RefreshDatabase;

    private PessoaFisica $pf;

    private PessoaJuridica $pj;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pf = PessoaFisica::factory()->create(['nome' => 'Mariana Alves', 'cpf' => '52998224725']);
        $this->pj = PessoaJuridica::factory()->create(['razao_social' => 'MAR Engenharia Ltda', 'cnpj' => '27543198000106']);
    }

    public function test_vinculo_so_da_planilha_aparece_sem_marca_de_responsavel(): void
    {
        $this->sugerir($this->pf, $this->pj);

        $this->verPf()->assertSee('Pessoa jurídica vinculada')->assertSee('27.543.198/0001-06')
            ->assertSee('MAR Engenharia Ltda')->assertDontSee('Responsável desde');
        $this->verPj()->assertSee('Pessoa física vinculada')->assertSee('529.982.247-25')
            ->assertSee('Mariana Alves')->assertDontSee('Responsável desde');
    }

    public function test_vinculo_manual_aparece_nas_duas_telas_com_a_data(): void
    {
        $this->responsavel($this->pj, $this->pf, '2026-12-28');

        $this->verPf()->assertSee('MAR Engenharia Ltda')->assertSee('Responsável desde 28/12/2026')
            ->assertDontSee('Nenhuma pessoa jurídica vinculada.');
        $this->verPj()->assertSee('Pessoa física vinculada')->assertSee('529.982.247-25')
            ->assertSee('Mariana Alves')->assertSee('Responsável desde 28/12/2026')
            ->assertDontSee('Nenhuma pessoa física vinculada.');
    }

    public function test_mesmo_par_nas_duas_origens_aparece_uma_vez_com_a_marca(): void
    {
        $this->sugerir($this->pf, $this->pj);
        $this->responsavel($this->pj, $this->pf, '2026-12-28');

        $telaPf = $this->verPf()->assertSee('Responsável desde 28/12/2026')->getContent();
        $telaPj = $this->verPj()->assertSee('Responsável desde 28/12/2026')->getContent();

        $this->assertSame(1, substr_count($telaPf, '27.543.198/0001-06'));
        $this->assertSame(1, substr_count($telaPj, '529.982.247-25'));
    }

    public function test_responsavel_encerrado_e_vinculo_descartado_nao_aparecem(): void
    {
        $novo = PessoaFisica::factory()->create(['nome' => 'Joaquim Souza']);
        $this->responsavel($this->pj, $this->pf, '2026-01-10');
        $this->responsavel($this->pj, $novo, '2026-12-28');

        $descartada = PessoaJuridica::factory()->create(['razao_social' => 'Descartada Ltda']);
        $this->sugerir($this->pf, $descartada)->delete();

        $this->verPf()->assertSee('Nenhuma pessoa jurídica vinculada.')
            ->assertDontSee('MAR Engenharia Ltda')->assertDontSee('Descartada Ltda');
        $this->verPj()->assertSee('Joaquim Souza')->assertDontSee('Mariana Alves');
        $this->verPj($descartada)->assertSee('Nenhuma pessoa física vinculada.')->assertDontSee('Mariana Alves');
    }

    public function test_responsavel_encerrado_que_veio_da_planilha_fica_sem_a_marca(): void
    {
        $novo = PessoaFisica::factory()->create(['nome' => 'Joaquim Souza']);
        $this->sugerir($this->pf, $this->pj);
        $this->responsavel($this->pj, $this->pf, '2026-01-10');
        $this->responsavel($this->pj, $novo, '2026-12-28');

        $this->verPf()->assertSee('MAR Engenharia Ltda')->assertDontSee('Responsável desde');
        $this->verPj()->assertSeeInOrder(['Joaquim Souza', 'Responsável desde 28/12/2026', 'Mariana Alves'])
            ->assertDontSee('10/01/2026');
    }

    public function test_pessoa_vinculada_excluida_nao_conta_e_nao_quebra_a_tela(): void
    {
        $outraPf = PessoaFisica::factory()->create();
        $outraPj = PessoaJuridica::factory()->create();
        foreach ([[$this->pf, $outraPj], [$outraPf, $this->pj]] as [$pf, $pj]) {
            $this->sugerir($pf, $pj);
            $this->responsavel($pj, $pf, '2026-12-28');
        }
        $outraPj->delete();
        $outraPf->delete();

        $this->verPf()->assertSee('Nenhuma pessoa jurídica vinculada.');
        $this->verPj()->assertSee('Nenhuma pessoa física vinculada.');
    }

    public function test_responsaveis_primeiro_e_depois_ordem_alfabetica(): void
    {
        foreach (['Zeta Ltda', 'Ágil Ltda', 'beta Ltda'] as $razao) {
            $this->sugerir($this->pf, PessoaJuridica::factory()->create(['razao_social' => $razao]));
        }
        $this->responsavel($this->pj, $this->pf, '2026-12-28');

        $this->verPf()->assertSeeInOrder(['MAR Engenharia Ltda', 'Ágil Ltda', 'beta Ltda', 'Zeta Ltda']);
    }

    public function test_titulos_antigos_sairam_das_duas_telas(): void
    {
        $this->verPf()->assertDontSee('Pessoas jurídicas sugeridas')->assertDontSee('Responsável pelas pessoas jurídicas');
        $this->verPj()->assertDontSee('Pessoas físicas sugeridas')->assertDontSee('carga da planilha')
            ->assertSee('Nenhuma pessoa física vinculada.');
    }

    private function sugerir(PessoaFisica $pf, PessoaJuridica $pj): VinculoSugerido
    {
        return VinculoSugerido::factory()->create(['pessoa_fisica_id' => $pf->id, 'pessoa_juridica_id' => $pj->id]);
    }

    private function responsavel(PessoaJuridica $pj, PessoaFisica $pf, string $inicio): void
    {
        app(DefinirResponsavel::class)->executar($pj, $pf, now()->parse($inicio));
    }

    private function verPf(): TestResponse
    {
        return $this->actingAs($this->usuarioCom('pessoa-list'))
            ->get(route('pessoa-fisica.show', $this->pf->id))->assertOk();
    }

    private function verPj(?PessoaJuridica $pj = null): TestResponse
    {
        return $this->actingAs($this->usuarioCom('pessoa-list'))
            ->get(route('pessoa-juridica.show', ($pj ?? $this->pj)->id))->assertOk();
    }
}
