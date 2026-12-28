<?php

namespace Tests\Feature\Uau;

use App\Enums\ModoSincronizacao;
use App\Enums\OrigemSincronizacao;
use App\Enums\StatusSincronizacao;
use App\Integrations\Uau\Conciliacao;
use App\Integrations\Uau\Jobs\ConciliarPessoasJob;
use App\Integrations\Uau\Jobs\ImportarPessoaJob;
use App\Integrations\Uau\OperacaoUau;
use App\Integrations\Uau\UauGateway;
use App\Models\IntegracaoLog;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Models\Sincronizacao;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\UauSimulado;
use Tests\TestCase;

/** Fatia 6b: conciliação de pessoas só com as alteradas no UAU, e a varredura semanal. */
class ConciliacaoIncrementalTest extends TestCase
{
    use RefreshDatabase, UauSimulado;

    /** Quinta-feira, 24/12/2026, 05:00: não é o dia da varredura (domingo). */
    private const QUINTA = '2026-12-24 05:00:00';

    private const DOMINGO = '2026-12-27 05:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        config(['uau.sincronizacao.dia_completa' => 0]);
        $this->travelTo(CarbonImmutable::parse(self::QUINTA));
    }

    public function test_sem_nenhuma_sincronizacao_concluida_a_primeira_e_completa(): void
    {
        $this->assertSame([ModoSincronizacao::Completa, null], Conciliacao::proximoModo());
    }

    public function test_dia_comum_com_completa_recente_pede_as_alteradas_desde_a_ultima_menos_um_dia(): void
    {
        $this->concluida(ModoSincronizacao::Completa, '2026-12-20 05:00:00');
        $this->concluida(ModoSincronizacao::Alteradas, '2026-12-23 05:00:00');

        [$modo, $desde] = Conciliacao::proximoModo();

        $this->assertSame(ModoSincronizacao::Alteradas, $modo);
        $this->assertSame('2026-12-22 00:00:00', $desde->toDateTimeString());
    }

    public function test_sincronizacao_que_falhou_nao_conta_como_ponto_de_partida(): void
    {
        $this->concluida(ModoSincronizacao::Completa, '2026-12-21 05:00:00');
        Sincronizacao::factory()->alteradas('2026-12-21')->create([
            'status' => StatusSincronizacao::Falhou,
            'iniciada_em' => '2026-12-23 05:00:00',
        ]);

        [, $desde] = Conciliacao::proximoModo();

        $this->assertSame('2026-12-20', $desde->toDateString());
    }

    public function test_dia_da_varredura_e_completa(): void
    {
        $this->travelTo(CarbonImmutable::parse(self::DOMINGO));
        $this->concluida(ModoSincronizacao::Completa, '2026-12-26 05:00:00');

        $this->assertSame(ModoSincronizacao::Completa, Conciliacao::proximoModo()[0]);
    }

    public function test_dia_da_varredura_vem_da_configuracao(): void
    {
        config(['uau.sincronizacao.dia_completa' => 4]); // quinta
        $this->concluida(ModoSincronizacao::Completa, '2026-12-23 05:00:00');

        $this->assertSame(ModoSincronizacao::Completa, Conciliacao::proximoModo()[0]);
    }

    public function test_sem_completa_nos_ultimos_sete_dias_a_proxima_e_completa(): void
    {
        $this->concluida(ModoSincronizacao::Completa, '2026-12-16 05:00:00');
        $this->concluida(ModoSincronizacao::Alteradas, '2026-12-23 05:00:00');

        $this->assertSame(ModoSincronizacao::Completa, Conciliacao::proximoModo()[0]);
    }

    public function test_forcar_completa(): void
    {
        $this->concluida(ModoSincronizacao::Completa, '2026-12-23 05:00:00');

        $this->assertSame(ModoSincronizacao::Completa, Conciliacao::proximoModo(forcarCompleta: true)[0]);
    }

    public function test_disparar_grava_o_modo_e_a_data_e_manda_a_data_ao_job(): void
    {
        $this->concluida(ModoSincronizacao::Completa, '2026-12-23 05:00:00');
        Bus::fake();

        $sincronizacao = Conciliacao::disparar(OrigemSincronizacao::Agendada);

        $this->assertSame(ModoSincronizacao::Alteradas, $sincronizacao->modo);
        $this->assertSame('2026-12-22', $sincronizacao->fresh()->alteradas_desde->toDateString());
        Bus::assertChained([
            \App\Integrations\Uau\Jobs\EnviarPessoasPendentesJob::class,
            \App\Integrations\Uau\Jobs\ImportarEmpresasJob::class,
            \App\Integrations\Uau\Jobs\ImportarObrasJob::class,
            fn (ConciliarPessoasJob $job) => $job->alteradasDesde === '2026-12-22',
            \App\Integrations\Uau\Jobs\ConcluirSincronizacaoJob::class,
        ]);
    }

    public function test_disparar_completa_manda_job_sem_data(): void
    {
        Bus::fake();

        $sincronizacao = Conciliacao::disparar(OrigemSincronizacao::Manual);

        $this->assertSame(ModoSincronizacao::Completa, $sincronizacao->modo);
        $this->assertNull($sincronizacao->alteradas_desde);
        Bus::assertChained([
            \App\Integrations\Uau\Jobs\EnviarPessoasPendentesJob::class,
            \App\Integrations\Uau\Jobs\ImportarEmpresasJob::class,
            \App\Integrations\Uau\Jobs\ImportarObrasJob::class,
            fn (ConciliarPessoasJob $job) => $job->alteradasDesde === null,
            \App\Integrations\Uau\Jobs\ConcluirSincronizacaoJob::class,
        ]);
    }

    public function test_job_de_alteradas_consulta_so_as_pessoas_do_sistema(): void
    {
        $uau = $this->simularUau();
        PessoaFisica::factory()->create(['cpf' => '52998224725']);   // alterada em 24/12
        PessoaFisica::factory()->create(['cpf' => '74620153826']);   // não alterada
        PessoaJuridica::factory()->create(['cnpj' => '27543198000106']); // alterada em 20/12, antes da data
        Queue::fake();

        (new ConciliarPessoasJob('2026-12-22'))->handle(app(UauGateway::class));

        Queue::assertPushed(ImportarPessoaJob::class, 1);
        Queue::assertPushed(ImportarPessoaJob::class, fn ($job) => $job->documento === '52998224725');
        // 11144477735 está alterada no UAU, mas não é pessoa do sistema.
        Queue::assertNotPushed(ImportarPessoaJob::class, fn ($job) => $job->documento === '11144477735');
        $this->assertCount(1, $uau->chamadas(OperacaoUau::PessoasAlteradas));
    }

    public function test_job_de_alteradas_reconhece_cnpj_mascarado_do_uau(): void
    {
        $this->simularUau();
        PessoaJuridica::factory()->create(['cnpj' => '27543198000106']);
        Queue::fake();

        (new ConciliarPessoasJob('2026-12-19'))->handle(app(UauGateway::class));

        Queue::assertPushed(ImportarPessoaJob::class, fn ($job) => $job->documento === '27543198000106');
    }

    public function test_job_de_alteradas_sem_nenhuma_alterada_nao_despacha_nada(): void
    {
        $this->simularUau(['pessoas-alteradas.json' => null]);
        PessoaFisica::factory()->create(['cpf' => '52998224725']);
        Queue::fake();

        (new ConciliarPessoasJob('2026-12-22'))->handle(app(UauGateway::class));

        Queue::assertNotPushed(ImportarPessoaJob::class);
    }

    public function test_cadeia_de_alteradas_conclui_e_o_log_guarda_so_o_resumo(): void
    {
        $this->simularUau();
        $this->concluida(ModoSincronizacao::Completa, '2026-12-23 05:00:00');

        $sincronizacao = Conciliacao::disparar(OrigemSincronizacao::Agendada)->fresh();

        $this->assertSame(StatusSincronizacao::Concluida, $sincronizacao->status);
        $log = IntegracaoLog::where('operacao', OperacaoUau::PessoasAlteradas->value)->sole();
        $this->assertSame(['total' => 2, 'codigos' => [1001, 2050]], $log->resposta);
        $this->assertStringNotContainsString('segredo-portal', $log->toJson());
        $this->assertSame("dataalt_pes >= '20261222'", $log->payload['condicaoConsultarPessoa']);
    }

    public function test_comando_com_completa_forca_a_varredura(): void
    {
        $this->concluida(ModoSincronizacao::Completa, '2026-12-23 05:00:00');
        Bus::fake();

        $this->artisan('uau:sincronizar --completa')
            ->expectsOutputToContain('(Completa)')
            ->assertSuccessful();

        $this->assertSame(ModoSincronizacao::Completa, Sincronizacao::latest('id')->first()->modo);
    }

    public function test_comando_sem_opcao_em_dia_comum_pede_as_alteradas(): void
    {
        $this->concluida(ModoSincronizacao::Completa, '2026-12-23 05:00:00');
        Bus::fake();

        $this->artisan('uau:sincronizar')
            ->expectsOutputToContain('(Alteradas desde 22/12/2026)')
            ->assertSuccessful();
    }

    public function test_tela_integracoes_mostra_o_tipo_da_sincronizacao(): void
    {
        $this->concluida(ModoSincronizacao::Completa, '2026-12-20 05:00:00');
        Sincronizacao::factory()->alteradas('2026-12-22')->create(['iniciada_em' => '2026-12-23 05:00:00']);

        $this->actingAs($this->usuarioCom('integracao-list'))
            ->get(route('integracao.index'))
            ->assertOk()
            ->assertSeeText('Tipo')
            ->assertSeeText('Completa')
            ->assertSeeText('Alteradas desde 22/12/2026');
    }

    private function concluida(ModoSincronizacao $modo, string $iniciadaEm): Sincronizacao
    {
        $inicio = CarbonImmutable::parse($iniciadaEm);

        return Sincronizacao::factory()->create([
            'modo' => $modo,
            'alteradas_desde' => $modo === ModoSincronizacao::Alteradas ? $inicio->subDays(2)->toDateString() : null,
            'status' => StatusSincronizacao::Concluida,
            'iniciada_em' => $inicio,
            'concluida_em' => $inicio->addMinutes(10),
        ]);
    }
}
