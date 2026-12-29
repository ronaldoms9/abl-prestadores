<?php

namespace Tests\Feature\Cadastros;

use App\Actions\Cadastros\CatalogoUau;
use App\Integrations\Uau\Exceptions\UauIndisponivel;
use App\Integrations\Uau\Jobs\CarregarCatalogoUauJob;
use App\Integrations\Uau\OperacaoUau;
use App\Models\Colaborador;
use App\Models\ColaboradorObra;
use App\Models\Empresa;
use App\Models\Obra;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\UauSimulado;
use Tests\TestCase;

/** Escolha das empresas e obras usadas no sistema (E1 fatia 7h). */
class EscolhaEmpresaObraTest extends TestCase
{
    use RefreshDatabase, UauSimulado;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->usuarioCom('empresa-obra-escolher');
        $this->actingAs($this->admin);
    }

    public function test_a_lista_vem_do_uau_sem_gravar_nada(): void
    {
        $this->simularUau();
        $this->assertSame('vazio', $this->lista()['situacao']);

        $this->postJson(route('empresa-escolha.atualizar'))->assertOk();
        $lista = $this->lista();

        $this->assertSame('pronto', $lista['situacao']);
        $this->assertNotNull($lista['carregado_em']);
        $this->assertSame(['Construtora Horizonte Ltda', 'Engenharia Araguaia Ltda', 'Incorporadora Cerrado SPE Ltda'], array_column($lista['empresas'], 'razao_social'));
        $this->assertSame(['codigo' => 1, 'cnpj_formatado' => '11.222.333/0001-81', 'em_uso' => false, 'obras' => 2],
            collect($lista['empresas'][0])->only(['codigo', 'cnpj_formatado', 'em_uso', 'obras'])->all());
        $this->assertSame(0, Empresa::count());
    }

    public function test_dois_pedidos_fazem_uma_consulta_so(): void
    {
        Queue::fake();

        $this->postJson(route('empresa-escolha.atualizar'));
        $this->postJson(route('empresa-escolha.atualizar'));

        Queue::assertPushedOn('uau-busca', CarregarCatalogoUauJob::class);
        Queue::assertPushedTimes(CarregarCatalogoUauJob::class, 1);
        $this->assertSame('consultando', $this->lista()['situacao']);
    }

    public function test_falha_do_uau_aparece_na_tela_mantem_a_lista_e_permite_tentar_de_novo(): void
    {
        $this->carregar();
        $this->simularUau()->falharEm(OperacaoUau::ObrasAtivas, new UauIndisponivel('UAU fora do ar.', 503));

        $this->postJson(route('empresa-escolha.atualizar'))->assertOk();

        $lista = $this->lista();
        $this->assertSame('falha', $lista['situacao']);
        $this->assertStringContainsString('não respondeu', $lista['mensagem']);
        $this->assertCount(3, $lista['empresas']);

        $this->carregar();
        $this->assertSame('pronto', $this->lista()['situacao']);
    }

    public function test_usar_a_empresa_grava_os_dados_na_hora_e_nao_marca_as_obras(): void
    {
        $this->carregar();

        $this->empresa(1, true)->assertOk();

        $empresa = Empresa::sole();
        $this->assertTrue($empresa->em_uso);
        $this->assertTrue($empresa->ativo);
        $this->assertSame('11222333000181', $empresa->cnpj);
        $this->assertNotNull($empresa->sincronizado_em);
        $this->assertSame(0, Obra::count());
        $this->assertTrue(Activity::where('event', 'empresa-em-uso')->where('subject_id', $empresa->id)->exists());
    }

    public function test_usar_atualiza_a_ja_importada_e_restaura_a_excluida(): void
    {
        $this->carregar();
        $antiga = Empresa::factory()->foraDeUso()->create(['uau_codigo' => 1, 'razao_social' => 'Nome antigo', 'ativo' => false]);
        $excluida = Empresa::factory()->foraDeUso()->create(['uau_codigo' => 2]);
        $excluida->delete();

        $this->empresa(1, true)->assertOk();
        $this->empresa(2, true)->assertOk();

        $this->assertSame('Construtora Horizonte Ltda', $antiga->fresh()->razao_social);
        $this->assertTrue($antiga->fresh()->ativo);
        $this->assertFalse($excluida->fresh()->trashed());
        $this->assertSame(2, Empresa::emUso()->count());
    }

    public function test_sem_lista_ou_fora_dela_nao_grava(): void
    {
        $this->empresa(1, true)->assertStatus(422)->assertJsonFragment(['message' => 'A lista do UAU expirou. Clique em "Atualizar lista" e escolha de novo.']);

        $this->carregar();
        $this->empresa(99, true)->assertStatus(422);

        $this->assertSame(0, Empresa::count());
    }

    public function test_obras_so_de_empresa_em_uso_uma_a_uma_ou_todas(): void
    {
        $this->carregar();
        $this->obras(1, ['OB01'], true)->assertStatus(422);

        $this->empresa(1, true);
        $this->obras(1, ['OB02'], true)->assertOk();

        $obra = Obra::sole();
        $this->assertSame('Condomínio Vale do Sol', $obra->descricao);
        $this->assertSame('2026-01-05', $obra->data_inicio->toDateString());
        $this->assertNull($obra->data_fim);
        $this->assertTrue($obra->em_uso);

        $this->obras(1, ['OB01', 'OB02'], true)->assertOk();
        $this->assertSame(2, Obra::emUso()->count());
        $this->assertSame([true, true], array_column($this->getJson(route('empresa-escolha.obras', 1))->json('obras'), 'em_uso'));

        $this->obras(1, ['OB01', 'OB02'], false)->assertOk()->assertJson(['success' => true]);
        $this->assertSame(0, Obra::emUso()->count());
        $this->assertSame(2, Obra::count(), 'nada é apagado');

        $this->obras(1, ['NAOEXISTE'], true)->assertStatus(422);
    }

    public function test_desmarcar_varias_mantem_as_que_tem_colaborador(): void
    {
        $empresa = Empresa::factory()->create(['uau_codigo' => 1]);
        [$principal, $rateioFuturo, $doDesligado, $livre] = array_map(
            fn ($codigo) => Obra::factory()->create(['empresa_id' => $empresa->id, 'uau_codigo' => $codigo, 'descricao' => "Obra {$codigo}"]),
            ['A', 'B', 'C', 'D'],
        );
        $aberto = Colaborador::factory()->create(['status' => 'ativo', 'empresa_id' => null, 'obra_id' => $principal->id]);
        ColaboradorObra::factory()->create(['colaborador_id' => $aberto->id, 'obra_id' => $rateioFuturo->id, 'inicio' => now()->addMonth()->toDateString(), 'fim' => null]);
        Colaborador::factory()->create(['status' => 'desligado', 'empresa_id' => null, 'obra_id' => $doDesligado->id]);

        $resposta = $this->obras(1, ['A', 'B', 'C', 'D'], false)->assertOk()->assertJson(['success' => false]);

        $this->assertStringContainsString('Obra A, Obra B', $resposta->json('message'));
        $this->assertEqualsCanonicalizing([$principal->id, $rateioFuturo->id], Obra::emUso()->pluck('id')->all());
    }

    public function test_deixar_de_usar_a_empresa_tira_as_obras(): void
    {
        $empresa = Empresa::factory()->create(['uau_codigo' => 1]);
        $obra = Obra::factory()->create(['empresa_id' => $empresa->id]);

        $this->empresa(1, false)->assertOk();

        $this->assertFalse($empresa->fresh()->em_uso);
        $this->assertFalse($obra->fresh()->em_uso);
        $this->assertTrue($obra->fresh()->ativo, 'a situação no UAU não muda');
    }

    public function test_empresa_com_colaborador_aberto_nao_sai_de_uso(): void
    {
        $contratante = Empresa::factory()->create(['uau_codigo' => 1]);
        Colaborador::factory()->create(['status' => 'ativo', 'empresa_id' => $contratante->id, 'obra_id' => null]);
        $obra = Obra::factory()->for(Empresa::factory()->create(['uau_codigo' => 2]))->create(['descricao' => 'Aurora']);
        Colaborador::factory()->create(['status' => 'pre_admissao', 'empresa_id' => null, 'obra_id' => $obra->id]);

        $this->assertStringContainsString('contratante de 1 colaborador', $this->empresa(1, false)->assertStatus(422)->json('message'));
        $this->assertStringContainsString('Aurora', $this->empresa(2, false)->assertStatus(422)->json('message'));

        $this->assertSame(2, Empresa::emUso()->count());
    }

    public function test_em_uso_que_saiu_do_uau_continua_na_lista_para_ser_retirada(): void
    {
        $this->carregar();
        Empresa::factory()->create(['uau_codigo' => 50, 'razao_social' => 'Encerrada', 'ativo' => false]);

        $linha = collect($this->lista()['empresas'])->firstWhere('codigo', 50);

        $this->assertFalse($linha['na_lista']);
        $this->assertTrue($linha['em_uso']);
        $this->empresa(50, false)->assertOk();
    }

    private function carregar(): void
    {
        $this->simularUau();
        CatalogoUau::atualizar();
    }

    private function lista(): array
    {
        return $this->getJson(route('empresa-escolha.lista'))->assertOk()->json();
    }

    private function empresa(int $codigo, bool $emUso)
    {
        return $this->postJson(route('empresa-escolha.empresa', $codigo), ['em_uso' => $emUso]);
    }

    private function obras(int $empresa, array $codigos, bool $emUso)
    {
        return $this->postJson(route('empresa-escolha.obras.store', $empresa), ['codigos' => $codigos, 'em_uso' => $emUso]);
    }
}
