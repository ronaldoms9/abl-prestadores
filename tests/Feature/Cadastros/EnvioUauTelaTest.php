<?php

namespace Tests\Feature\Cadastros;

use App\Enums\EnvioUau;
use App\Integrations\Uau\Jobs\EnviarPessoaUauJob;
use App\Integrations\Uau\Jobs\EnviarPessoasPendentesJob;
use App\Integrations\Uau\OperacaoUau;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\UauSimulado;
use Tests\TestCase;

/** Envio ao UAU a partir do cadastro e da tela da pessoa (E2 fatia 4), feito na sincronização (E1 fatia 7f). */
class EnvioUauTelaTest extends TestCase
{
    use RefreshDatabase, UauSimulado;

    private User $rh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rh = $this->usuarioCom('pessoa-list', 'pessoa-create', 'pessoa-edit');
    }

    public function test_pessoa_nova_fica_pendente_ate_a_sincronizacao(): void
    {
        Queue::fake();

        $this->salvarPf()->assertOk();

        $pf = PessoaFisica::sole();
        $this->assertSame(EnvioUau::Pendente, $pf->uau_envio);
        Queue::assertNotPushed(EnviarPessoaUauJob::class);

        (new EnviarPessoasPendentesJob())->handle();

        Queue::assertPushed(EnviarPessoaUauJob::class, fn ($job) => $job->tipo === 'pessoa-fisica' && $job->id === $pf->id);
    }

    public function test_sincronizacao_envia_so_as_pendentes(): void
    {
        Queue::fake();
        $pendente = PessoaFisica::factory()->create(['uau_envio' => EnvioUau::Pendente]);
        $pj = PessoaJuridica::factory()->create(['uau_envio' => EnvioUau::Pendente]);
        PessoaFisica::factory()->create(['uau_envio' => EnvioUau::Erro]);
        PessoaFisica::factory()->create(['uau_envio' => EnvioUau::Conflito]);
        PessoaFisica::factory()->create(['uau_envio' => EnvioUau::Sincronizada]);

        (new EnviarPessoasPendentesJob())->handle();

        Queue::assertPushed(EnviarPessoaUauJob::class, 2);
        Queue::assertPushed(EnviarPessoaUauJob::class, fn ($job) => $job->id === $pendente->id && $job->tipo === 'pessoa-fisica');
        Queue::assertPushed(EnviarPessoaUauJob::class, fn ($job) => $job->id === $pj->id && $job->tipo === 'pessoa-juridica');
    }

    public function test_sincronizacao_nao_envia_com_a_gravacao_desligada(): void
    {
        config(['uau.fake' => false, 'uau.gravar_pessoas' => false]);
        Queue::fake();
        PessoaFisica::factory()->create(['uau_envio' => EnvioUau::Pendente]);

        (new EnviarPessoasPendentesJob())->handle();

        Queue::assertNothingPushed();
    }

    public function test_alterar_so_dado_que_nao_vai_ao_uau_nao_envia(): void
    {
        $pf = PessoaFisica::factory()->create(['cpf' => '11144477735', 'uau_envio' => EnvioUau::Sincronizada]);
        Queue::fake();

        $this->salvarPf($this->dadosDe($pf) + ['bancos' => []], $pf->id)->assertOk();

        Queue::assertNotPushed(EnviarPessoaUauJob::class);
        $this->assertSame(EnvioUau::Sincronizada, $pf->refresh()->uau_envio);
    }

    public function test_alterar_campo_que_vai_ao_uau_envia(): void
    {
        $pf = PessoaFisica::factory()->create(['cpf' => '11144477735', 'uau_envio' => EnvioUau::Sincronizada]);
        Queue::fake();

        $this->salvarPf(['nome' => 'Nome Novo'] + $this->dadosDe($pf), $pf->id)->assertOk();

        // Marcada para a próxima sincronização, sem ir à fila agora (E1 fatia 7f).
        $this->assertSame(EnvioUau::Pendente, $pf->refresh()->uau_envio);
        Queue::assertNotPushed(EnviarPessoaUauJob::class);
        $this->assertSame(EnvioUau::Pendente, $pf->refresh()->uau_envio);
    }

    public function test_tela_mostra_o_selo_e_a_tabela_do_conflito(): void
    {
        $this->simularUau();
        $pf = PessoaFisica::factory()->create(['cpf' => '52998224725', 'nome' => 'Mariana R.', 'uau_codigo' => null]);
        EnviarPessoaUauJob::dispatch('pessoa-fisica', $pf->id);

        $this->actingAs($this->rh)->get(route('pessoa-fisica.show', $pf->id))
            ->assertOk()
            ->assertSee('Conflito com o UAU')
            ->assertSee('já existe no UAU')
            ->assertSee('Mariana Alves Ribeiro')
            ->assertSee('Usar o do UAU');
    }

    public function test_usar_o_do_uau_aplica_os_campos_e_liga_o_codigo(): void
    {
        $this->simularUau();
        $pf = PessoaFisica::factory()->create(['cpf' => '52998224725', 'nome' => 'Mariana R.', 'uau_codigo' => null]);
        EnviarPessoaUauJob::dispatch('pessoa-fisica', $pf->id);

        $this->resolver($pf, 'uau')->assertOk();

        $pf->refresh();
        $this->assertSame('Mariana Alves Ribeiro', $pf->nome);
        $this->assertSame(1001, $pf->uau_codigo);
        $this->assertSame(EnvioUau::Sincronizada, $pf->uau_envio);
        $this->assertNull($pf->uau_conflito);
        $this->assertDatabaseHas('activity_log', ['event' => 'pessoa-uau-conflito-resolvido', 'subject_id' => $pf->id]);
    }

    public function test_usar_o_do_sistema_grava_no_uau_por_cima(): void
    {
        $uau = $this->simularUau();
        $pf = PessoaFisica::factory()->create(['cpf' => '52998224725', 'nome' => 'Mariana R.', 'uau_codigo' => null]);
        EnviarPessoaUauJob::dispatch('pessoa-fisica', $pf->id);

        $this->resolver($pf, 'sistema')->assertOk();
        $this->assertSame(EnvioUau::Pendente, $pf->refresh()->uau_envio);
        $this->assertSame([], $uau->chamadas(OperacaoUau::GravarPessoa));

        (new EnviarPessoasPendentesJob())->handle();

        $pf->refresh();
        $this->assertSame(EnvioUau::Sincronizada, $pf->uau_envio);
        $this->assertSame(1001, $pf->uau_codigo);
        $this->assertSame(1001, $uau->chamadas(OperacaoUau::GravarPessoa)[0]['argumentos']['info_pes']['cod_pes']);
        $this->assertSame('Mariana R.', $uau->pessoaPorDocumento('52998224725')->nome);
    }

    public function test_resolver_sem_conflito_e_recusado(): void
    {
        $pj = PessoaJuridica::factory()->create(['uau_envio' => EnvioUau::Sincronizada]);

        $this->resolver($pj, 'uau', 'pessoa-juridica')->assertStatus(422)->assertJson(['success' => false]);
    }

    public function test_enviar_de_novo_depois_de_erro(): void
    {
        $this->simularUau();
        $pf = PessoaFisica::factory()->create(['cpf' => '11144477735', 'uau_codigo' => null, 'uau_envio' => EnvioUau::Erro, 'uau_envio_erro' => 'falhou']);

        $this->actingAs($this->rh)->postJson(route('pessoa-uau.enviar', ['pessoa-fisica', $pf->id]))
            ->assertOk()->assertJsonFragment(['message' => 'Pessoa marcada para envio. Ela vai ao UAU na próxima sincronização.']);
        $this->assertSame(EnvioUau::Pendente, $pf->refresh()->uau_envio);

        (new EnviarPessoasPendentesJob())->handle();

        $this->assertSame(EnvioUau::Sincronizada, $pf->refresh()->uau_envio);
        $this->assertNull($pf->uau_envio_erro);
        $this->assertNotNull($pf->uau_codigo);
    }

    public function test_comando_envia_as_pendentes_e_com_erros_as_que_falharam(): void
    {
        $this->simularUau();
        Queue::fake();
        PessoaFisica::factory()->create(['uau_envio' => EnvioUau::Pendente]);
        PessoaJuridica::factory()->create(['uau_envio' => EnvioUau::Erro]);
        PessoaJuridica::factory()->create(['uau_envio' => EnvioUau::Conflito]);

        $this->artisan('uau:enviar-pessoas')->assertSuccessful();
        Queue::assertPushed(EnviarPessoaUauJob::class, 1);

        // A pendente já está na fila: o job é único por pessoa e não entra de novo. Entra só a com erro.
        $this->artisan('uau:enviar-pessoas', ['--erros' => true])->assertSuccessful();
        Queue::assertPushed(EnviarPessoaUauJob::class, 2);
    }

    public function test_comando_nao_envia_com_a_gravacao_desligada(): void
    {
        config(['uau.fake' => false, 'uau.gravar_pessoas' => false]);
        Queue::fake();
        PessoaFisica::factory()->create(['uau_envio' => EnvioUau::Pendente]);

        $this->artisan('uau:enviar-pessoas')->expectsOutputToContain('desligada')->assertSuccessful();
        Queue::assertNothingPushed();
    }

    private function salvarPf(array $dados = [], ?int $id = null)
    {
        return $this->actingAs($this->rh)->postJson(route('pessoa-fisica.store', $id ? [$id] : []), $dados + [
            'nome' => 'Joana Prado',
            'cpf' => '111.444.777-35',
            'email' => 'joana@example.com',
        ]);
    }

    private function dadosDe(PessoaFisica $pf): array
    {
        return [
            'nome' => $pf->nome,
            'cpf' => $pf->cpf,
            'nascimento' => $pf->nascimento?->toDateString(),
            'email' => $pf->email,
            'telefone' => $pf->telefone,
            'endereco' => $pf->endereco?->toArray() ?? [],
            'ativo' => $pf->ativo,
        ];
    }

    private function resolver(PessoaFisica|PessoaJuridica $pessoa, string $lado, string $cadastro = 'pessoa-fisica')
    {
        return $this->actingAs($this->rh)->postJson(route('pessoa-uau.conflito', [$cadastro, $pessoa->id]), ['lado' => $lado]);
    }
}
