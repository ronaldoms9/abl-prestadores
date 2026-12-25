<?php

namespace Tests\Feature\Pessoas;

use App\Actions\Pessoas\ReprocessarCarga;
use App\Enums\ResultadoImportacao;
use App\Enums\StatusImportacao;
use App\Integrations\Uau\Jobs\ProcessarImportacaoPessoasJob;
use App\Models\ImportacaoPessoa;
use App\Models\ImportacaoPessoaLinha;
use App\Models\User;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Fatia 5c: reprocessar uma carga de planilha que falhou ou parou. */
class ReprocessarCargaTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->usuario = $this->usuarioCom('pessoa-importar');
        config(['uau.planilha.parada_minutos' => 15]);
    }

    public function test_carga_que_falhou_volta_para_a_fila_sem_o_erro(): void
    {
        Queue::fake();
        $importacao = $this->carga(StatusImportacao::Falhou, iniciada: true, erro: 'UAU fora do ar.');

        $this->actingAs($this->usuario)
            ->postJson(route('importacao-pessoa.reprocessar', $importacao->id))
            ->assertOk()
            ->assertJson(['success' => true]);

        $importacao->refresh();
        $this->assertSame(StatusImportacao::Processando, $importacao->status);
        $this->assertNull($importacao->erro);
        $this->assertNull($importacao->resumo);
        Queue::assertPushedOn('uau', ProcessarImportacaoPessoasJob::class, fn ($job) => $job->importacaoId === $importacao->id);
        $this->assertDatabaseHas('activity_log', [
            'event' => 'planilha-reprocessada',
            'subject_id' => $importacao->id,
            'causer_id' => $this->usuario->id,
        ]);
    }

    public function test_carga_pendente_parada_volta_para_a_fila_como_pendente(): void
    {
        Queue::fake();
        $importacao = $this->carga(StatusImportacao::Pendente, minutosAtras: 20);

        $this->actingAs($this->usuario)
            ->postJson(route('importacao-pessoa.reprocessar', $importacao->id))
            ->assertOk();

        $this->assertSame(StatusImportacao::Pendente, $importacao->fresh()->status);
        Queue::assertPushed(ProcessarImportacaoPessoasJob::class);
    }

    public function test_carga_em_andamento_recente_e_recusada(): void
    {
        Queue::fake();
        $importacao = $this->carga(StatusImportacao::Processando, iniciada: true, minutosAtras: 20);
        // Uma linha voltou do UAU há pouco: a carga anda.
        $importacao->linhas()->first()->update(['resultado_pf' => ResultadoImportacao::Importada]);

        $this->assertFalse($importacao->fresh()->parada());
        $this->actingAs($this->usuario)
            ->postJson(route('importacao-pessoa.reprocessar', $importacao->id))
            ->assertStatus(422)
            ->assertJson(['message' => 'A carga está em andamento. Aguarde alguns minutos.']);

        Queue::assertNothingPushed();
    }

    public function test_carga_concluida_e_recusada(): void
    {
        Queue::fake();
        $importacao = $this->carga(StatusImportacao::Concluida, iniciada: true, minutosAtras: 60);

        $this->actingAs($this->usuario)
            ->postJson(route('importacao-pessoa.reprocessar', $importacao->id))
            ->assertStatus(422);

        $this->assertSame(StatusImportacao::Concluida, $importacao->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_trava_de_job_unico_esquecida_nao_bloqueia_o_reenvio(): void
    {
        Queue::fake();
        $importacao = $this->carga(StatusImportacao::Pendente, minutosAtras: 20);
        // Job perdido com a fila: a trava de 1 h continua no cache.
        $this->assertTrue((new UniqueLock(app(Cache::class)))->acquire(new ProcessarImportacaoPessoasJob($importacao->id)));

        app(ReprocessarCarga::class)->executar($importacao);

        Queue::assertPushed(ProcessarImportacaoPessoasJob::class);
    }

    public function test_fila_fora_do_ar_no_reprocessamento_deixa_a_carga_como_falhou(): void
    {
        $importacao = $this->carga(StatusImportacao::Falhou, iniciada: true, erro: 'UAU fora do ar.');
        Bus::shouldReceive('dispatch')->andThrow(new RuntimeException('getaddrinfo for redis failed'));

        $this->actingAs($this->usuario)
            ->postJson(route('importacao-pessoa.reprocessar', $importacao->id))
            ->assertStatus(422)
            ->assertJson(['message' => ReprocessarCarga::ERRO_FILA]);

        $importacao->refresh();
        $this->assertSame(StatusImportacao::Falhou, $importacao->status);
        $this->assertSame(ReprocessarCarga::ERRO_FILA, $importacao->erro);
    }

    public function test_fila_fora_do_ar_no_upload_grava_a_carga_como_falhou_com_a_mensagem(): void
    {
        Bus::shouldReceive('dispatch')->andThrow(new RuntimeException('getaddrinfo for redis failed'));
        $arquivo = UploadedFile::fake()->createWithContent('prestadores.csv', "cpf;cnpj\n52998224725;\n");

        $resposta = $this->actingAs($this->usuario)->post(route('importacao-pessoa.store'), ['arquivo' => $arquivo]);

        $importacao = ImportacaoPessoa::sole();
        $resposta->assertRedirect(route('importacao-pessoa.show', $importacao->id))
            ->assertSessionHas('error', ReprocessarCarga::ERRO_FILA);
        $this->assertSame(StatusImportacao::Falhou, $importacao->status);
        $this->assertSame(1, $importacao->resumo['nao_processadas']);
    }

    public function test_tela_mostra_o_botao_so_quando_pode_reprocessar(): void
    {
        $parada = $this->carga(StatusImportacao::Pendente, minutosAtras: 20);
        $recente = $this->carga(StatusImportacao::Pendente);
        $falhou = $this->carga(StatusImportacao::Falhou, iniciada: true, erro: 'UAU fora do ar.');

        $this->actingAs($this->usuario)->get(route('importacao-pessoa.show', $parada->id))
            ->assertOk()
            ->assertSee('id="reprocessar"', false)
            ->assertSee('A carga está sem andamento desde')
            ->assertDontSee('A página se atualiza sozinha');

        $this->get(route('importacao-pessoa.show', $recente->id))
            ->assertOk()
            ->assertDontSee('id="reprocessar"', false)
            ->assertSee('Processando: 0 de 1 linhas');

        $this->get(route('importacao-pessoa.show', $falhou->id))
            ->assertOk()
            ->assertSee('id="reprocessar"', false)
            ->assertSee('A carga parou: UAU fora do ar.');
    }

    private function carga(StatusImportacao $status, bool $iniciada = false, ?string $erro = null, int $minutosAtras = 0): ImportacaoPessoa
    {
        $this->travel(-$minutosAtras)->minutes();

        $importacao = ImportacaoPessoa::factory()->create([
            'status' => $status,
            'total_linhas' => 1,
            'erro' => $erro,
            'iniciada_em' => $iniciada ? now() : null,
        ]);
        ImportacaoPessoaLinha::factory()->for($importacao, 'importacao')->create([
            'linha' => 2,
            'cnpj' => null,
            'resultado_pf' => null,
            'resultado_pj' => null,
        ]);

        $this->travelBack();

        return $importacao;
    }
}
