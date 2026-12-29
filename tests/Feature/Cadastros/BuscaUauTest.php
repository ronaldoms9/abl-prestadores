<?php

namespace Tests\Feature\Cadastros;

use App\Integrations\Uau\Exceptions\UauIndisponivel;
use App\Integrations\Uau\Jobs\BuscarPessoaUauJob;
use App\Integrations\Uau\OperacaoUau;
use App\Models\IntegracaoLog;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\UauSimulado;
use Tests\TestCase;

/** Busca no sistema e no UAU no início do cadastro de PF e PJ (E2 fatia 4a). */
class BuscaUauTest extends TestCase
{
    use RefreshDatabase, UauSimulado;

    private User $rh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rh = $this->usuarioCom('pessoa-list', 'pessoa-create', 'pessoa-edit');
    }

    public function test_pessoa_do_sistema_abre_a_edicao_sem_chamar_o_uau(): void
    {
        $uau = $this->simularUau();
        $pessoa = PessoaFisica::factory()->create(['cpf' => '11144477735']);

        $this->actingAs($this->rh)
            ->postJson(route('busca-uau.iniciar', 'pessoa-fisica'), ['documento' => '111.444.777-35'])
            ->assertOk()
            ->assertJson(['situacao' => 'local', 'url' => route('pessoa-fisica.form', $pessoa->id), 'modal' => true]);

        $this->assertSame([], $uau->chamadas());
        $this->assertSame(0, IntegracaoLog::count());
    }

    public function test_quem_nao_edita_vai_para_o_detalhe(): void
    {
        $this->simularUau();
        $pessoa = PessoaFisica::factory()->create(['cpf' => '11144477735']);

        $this->actingAs($this->usuarioCom('pessoa-list', 'pessoa-create'))
            ->postJson(route('busca-uau.iniciar', 'pessoa-fisica'), ['documento' => '11144477735'])
            ->assertOk()
            ->assertJson(['url' => route('pessoa-fisica.show', $pessoa->id), 'modal' => false]);
    }

    public function test_pf_encontrada_no_uau_e_importada_e_abre_a_edicao(): void
    {
        $this->simularUau();

        $resultado = $this->buscar('pessoa-fisica', '529.982.247-25');

        $pessoa = PessoaFisica::sole();
        $this->assertSame('52998224725', $pessoa->cpf);
        $this->assertNotNull($pessoa->uau_codigo);
        $resultado->assertJson(['situacao' => 'encontrada', 'url' => route('pessoa-fisica.form', $pessoa->id), 'modal' => true]);
        $this->assertStringContainsString('Encontrada no UAU', $resultado->json('mensagem'));
        $this->assertSame(1, IntegracaoLog::where('operacao', 'pessoa-por-documento')->count(), 'a consulta deixa a linha em integracao_logs');
    }

    public function test_pj_encontrada_no_uau_e_importada(): void
    {
        $this->simularUau();

        $resultado = $this->buscar('pessoa-juridica', '27.543.198/0001-06');

        $pessoa = PessoaJuridica::sole();
        $resultado->assertJson(['situacao' => 'encontrada', 'url' => route('pessoa-juridica.form', $pessoa->id)]);
    }

    public function test_inativa_no_uau_vem_com_aviso(): void
    {
        $this->simularUau();

        $resultado = $this->buscar('pessoa-fisica', '74620153826');

        $resultado->assertJson(['situacao' => 'encontrada']);
        $this->assertStringContainsString('inativa no UAU', $resultado->json('mensagem'));
        $this->assertFalse(PessoaFisica::sole()->ativo);
    }

    public function test_nao_encontrada_abre_o_cadastro_novo_com_o_documento(): void
    {
        $this->simularUau();

        $resultado = $this->buscar('pessoa-fisica', '11144477735');

        $resultado->assertJson([
            'situacao' => 'nao_encontrada',
            'url' => route('pessoa-fisica.form', ['documento' => '11144477735', 'uau' => 'nao_encontrada']),
            'modal' => true,
        ]);
        $this->assertSame(0, PessoaFisica::count());
    }

    public function test_uau_fora_do_ar_vira_falha_sem_criar_nada(): void
    {
        $this->simularUau()->falharEm(OperacaoUau::PessoaPorDocumento, new UauIndisponivel('UAU fora do ar.', 503));

        $resultado = $this->buscar('pessoa-juridica', '11222333000181');

        $resultado->assertJson([
            'situacao' => 'falha',
            'url' => route('pessoa-juridica.form', ['documento' => '11222333000181', 'uau' => 'falha']),
        ]);
        $this->assertStringContainsString('não respondeu', $resultado->json('mensagem'));
        $this->assertSame(0, PessoaJuridica::count());
    }

    public function test_documento_invalido_ou_do_tipo_errado_e_recusado_sem_job(): void
    {
        Queue::fake();

        foreach ([['pessoa-fisica', '11144477734'], ['pessoa-fisica', '27543198000106'], ['pessoa-juridica', '52998224725'], ['pessoa-juridica', '']] as [$tipo, $documento]) {
            $this->actingAs($this->rh)
                ->postJson(route('busca-uau.iniciar', $tipo), ['documento' => $documento])
                ->assertStatus(422);
        }

        Queue::assertNothingPushed();
    }

    public function test_pessoa_excluida_e_recusada(): void
    {
        Queue::fake();
        PessoaFisica::factory()->create(['cpf' => '11144477735'])->delete();

        $this->actingAs($this->rh)
            ->postJson(route('busca-uau.iniciar', 'pessoa-fisica'), ['documento' => '11144477735'])
            ->assertStatus(422)
            ->assertJsonFragment(['success' => false]);

        Queue::assertNothingPushed();
    }

    public function test_enquanto_o_job_nao_roda_a_situacao_e_consultando_na_fila_uau_busca(): void
    {
        Queue::fake();

        $inicio = $this->actingAs($this->rh)
            ->postJson(route('busca-uau.iniciar', 'pessoa-fisica'), ['documento' => '11144477735'])
            ->assertOk()
            ->assertJson(['situacao' => 'consultando']);

        Queue::assertPushedOn('uau-busca', BuscarPessoaUauJob::class);
        $this->getJson($inicio->json('acompanhar'))->assertOk()->assertJson(['situacao' => 'consultando']);
    }

    public function test_job_nao_consulta_o_uau_se_a_pessoa_foi_criada_no_meio_tempo(): void
    {
        Queue::fake();
        $inicio = $this->actingAs($this->rh)
            ->postJson(route('busca-uau.iniciar', 'pessoa-fisica'), ['documento' => '11144477735']);
        $pessoa = PessoaFisica::factory()->create(['cpf' => '11144477735']);
        $uau = $this->simularUau();

        Queue::pushed(BuscarPessoaUauJob::class)->first()->handle(app(\App\Actions\Uau\ImportarPessoa::class));

        $this->assertSame([], $uau->chamadas());
        $this->getJson($inicio->json('acompanhar'))->assertJson(['situacao' => 'encontrada', 'url' => route('pessoa-fisica.form', $pessoa->id)]);
    }

    public function test_outro_usuario_nao_le_o_andamento(): void
    {
        $this->simularUau();
        $inicio = $this->actingAs($this->rh)
            ->postJson(route('busca-uau.iniciar', 'pessoa-fisica'), ['documento' => '11144477735']);

        $this->actingAs($this->usuarioCom('pessoa-create'))->getJson($inicio->json('acompanhar'))->assertNotFound();
        $this->actingAs($this->rh)->getJson(route('busca-uau.resultado', '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d'))->assertNotFound();
    }

    public function test_formulario_novo_vem_com_o_documento_e_o_aviso(): void
    {
        $this->actingAs($this->rh)
            ->get(route('pessoa-fisica.form', ['documento' => '11144477735', 'uau' => 'falha']))
            ->assertOk()
            ->assertSee('111.444.777-35')
            ->assertSee('Confira no UAU');

        $this->actingAs($this->rh)
            ->get(route('pessoa-juridica.form', ['documento' => '11222333000181', 'uau' => 'nao_encontrada']))
            ->assertOk()
            ->assertSee('11.222.333/0001-81')
            ->assertSee('não foi encontrado');
    }

    public function test_lista_aponta_o_botao_novo_para_a_busca(): void
    {
        $this->actingAs($this->rh)->get(route('pessoa.index'))
            ->assertOk()
            ->assertSee(route('busca-uau.form', 'pessoa-fisica'), false);

        $this->actingAs($this->rh)->get(route('busca-uau.form', 'pessoa-juridica'))
            ->assertOk()
            ->assertSee('CNPJ');
    }

    /** Inicia a busca e lê o resultado; com a fila síncrona dos testes, o job já rodou. */
    private function buscar(string $tipo, string $documento): \Illuminate\Testing\TestResponse
    {
        $inicio = $this->actingAs($this->rh)
            ->postJson(route('busca-uau.iniciar', $tipo), ['documento' => $documento])
            ->assertOk()
            ->assertJson(['situacao' => 'consultando']);

        return $this->getJson($inicio->json('acompanhar'))->assertOk();
    }
}
