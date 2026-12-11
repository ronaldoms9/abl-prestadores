<?php

namespace Tests\Feature\Titulos;

use App\Actions\Fechamento\ReabrirCompetencia;
use App\Actions\Notas\AprovarNota;
use App\Actions\Titulos\EnviarTituloPagar;
use App\Actions\Titulos\GerarTituloPagar;
use App\Enums\DirecaoIntegracao;
use App\Enums\StatusCompetencia;
use App\Enums\StatusFechamento;
use App\Enums\StatusNota;
use App\Enums\StatusTituloPagar;
use App\Integrations\Uau\Exceptions\UauIndisponivel;
use App\Integrations\Uau\Exceptions\UauRejeitou;
use App\Integrations\Uau\FakeUauClient;
use App\Integrations\Uau\Jobs\EnviarTituloPagarUauJob;
use App\Integrations\Uau\Mappers\TituloPagarPayload;
use App\Integrations\Uau\OperacaoUau;
use App\Models\Colaborador;
use App\Models\Competencia;
use App\Models\Empresa;
use App\Models\Fechamento;
use App\Models\IntegracaoLog;
use App\Models\NotaFiscal;
use App\Models\Obra;
use App\Models\PessoaJuridica;
use App\Models\TituloPagar;
use App\Models\UauMapeamento;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\UauSimulado;
use Tests\TestCase;

/** Título de contas a pagar no UAU (E5 fatia 6), sempre com o UAU simulado. */
class TituloPagarUauTest extends TestCase
{
    use RefreshDatabase, UauSimulado;

    private FakeUauClient $uau;

    private Obra $obraA;

    private Obra $obraB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uau = $this->simularUau();
        $this->travarHoje('2026-11-20');

        $empresa = Empresa::factory()->create(['uau_codigo' => 7]);
        $this->obraA = Obra::factory()->create(['empresa_id' => $empresa->id, 'uau_codigo' => 'OBA', 'descricao' => 'Obra A']);
        $this->obraB = Obra::factory()->create(['empresa_id' => $empresa->id, 'uau_codigo' => 'OBB', 'descricao' => 'Obra B']);
        $this->depara(TituloPagarPayload::INSUMO, '*', 'SERV-PJ');
        $this->depara(TituloPagarPayload::UNIDADE, '*', 'UN');
    }

    public function test_vencimento_no_dia_configurado_do_mes_seguinte_ou_no_proximo_dia_util(): void
    {
        $this->assertSame('2026-11-05', GerarTituloPagar::vencimento('2026-10', CarbonImmutable::parse('2026-11-02'))->toDateString());
        $this->assertSame('2026-11-05', GerarTituloPagar::vencimento('2026-10', CarbonImmutable::parse('2026-11-05'))->toDateString(), 'no próprio dia ainda vale');
        // 2026-11-06 é sexta: o seguinte útil é segunda, 09.
        $this->assertSame('2026-11-09', GerarTituloPagar::vencimento('2026-10', CarbonImmutable::parse('2026-11-06'))->toDateString());

        config(['uau.titulo.dia_vencimento' => 31]);
        $this->assertSame('2027-02-28', GerarTituloPagar::vencimento('2027-01', CarbonImmutable::parse('2027-01-31'))->toDateString(), 'dia além do mês cai no último');
    }

    public function test_aprovar_a_nota_gera_um_titulo_por_obra_e_envia_ao_uau(): void
    {
        $nota = $this->notaComRateio([[$this->obraA, 2000], [$this->obraB, 1000]], liquido: 1000.00);

        app(AprovarNota::class)->executar($nota, User::factory()->create());

        $titulos = TituloPagar::query()->orderBy('obra_id')->get();
        $this->assertCount(2, $titulos);
        $this->assertSame([666.67, 333.33], $titulos->map(fn ($t) => (float) $t->valor)->all(), 'proporcional ao líquido de cada obra; a sobra vai para a última');
        $this->assertSame(1000.0, (float) $titulos->sum('valor'));
        $this->assertTrue($titulos->every(fn ($t) => $t->vencimento->toDateString() === '2026-12-05'));
        $this->assertTrue($titulos->every(fn ($t) => $t->status === StatusTituloPagar::Enviado && $t->uau_processo !== null && $t->uau_enviado_em !== null));
        $this->assertSame("titulo:2026-11:{$nota->colaborador_id}:{$this->obraA->id}", $titulos[0]->chave_idempotencia);

        $gerar = $this->uau->chamadas(OperacaoUau::GerarProcessoPagamento);
        $this->assertCount(2, $gerar);
        $corpo = $gerar[0]['argumentos'];
        $this->assertSame(7, $corpo['Empresa']);
        $this->assertSame('OBA', $corpo['Obra']);
        $this->assertSame(1, $corpo['TipoProcesso']);
        $this->assertSame(0, $corpo['TipoItem']);
        $this->assertSame([['Datavencimento' => '2026-12-05T00:00:00', 'Valor' => 666.67]], $corpo['Parcelas']);
        $this->assertSame('SERV-PJ', $corpo['Itens'][0]['Item']);
        $this->assertSame('UN', $corpo['Itens'][0]['Unidade']);
        $this->assertArrayNotHasKey('DocumentoFiscal', $corpo['Parcelas'][0], 'a nota não existe no UAU');
        $this->assertStringContainsString('NFS-e '.$nota->numero, $corpo['HistoricoLancContabil']);
        $this->assertCount(0, $this->uau->chamadas(OperacaoUau::ConsultarProcessos), 'primeira tentativa não consulta');

        $log = IntegracaoLog::where('operacao', OperacaoUau::GerarProcessoPagamento->value)->first();
        $this->assertSame(DirecaoIntegracao::Saida, $log->direcao);
        $this->assertSame('titulo-pagar', $log->entidade_type);
    }

    public function test_gerar_de_novo_nao_duplica_e_agrupamento_unico_gera_um_titulo(): void
    {
        $nota = $this->notaComRateio([[$this->obraA, 2000], [$this->obraB, 1000]], aprovada: true);

        app(GerarTituloPagar::class)->executar($nota);
        app(GerarTituloPagar::class)->executar($nota);
        $this->assertSame(2, TituloPagar::count());
        $this->assertCount(2, $this->uau->chamadas(OperacaoUau::GerarProcessoPagamento));

        config(['uau.titulo.agrupamento' => 'unico']);
        $outra = $this->notaComRateio([[$this->obraA, 2000], [$this->obraB, 1000]], aprovada: true, obraPrincipal: $this->obraB);
        $titulos = app(GerarTituloPagar::class)->executar($outra);
        $this->assertCount(1, $titulos);
        $this->assertSame($this->obraB->id, $titulos[0]->obra_id);
        $this->assertSame(3000.0, (float) $titulos[0]->valor);
    }

    public function test_valor_bruto_por_configuracao_e_liquido_calculado_sem_valor_liquido(): void
    {
        $nota = $this->notaComRateio([[$this->obraA, 3000]], aprovada: true);
        $nota->forceFill(['valor_bruto' => 3000, 'valor_retencoes' => 165, 'valor_liquido' => null])->save();
        $this->assertSame(2835.0, GerarTituloPagar::valorTotal($nota));

        config(['uau.titulo.valor' => 'bruto']);
        $this->assertSame(3000.0, GerarTituloPagar::valorTotal($nota));
    }

    public function test_so_nota_aprovada_gera_titulo(): void
    {
        $nota = $this->notaComRateio([[$this->obraA, 3000]]);

        $this->expectException(ValidationException::class);
        app(GerarTituloPagar::class)->executar($nota);
    }

    public function test_de_para_da_obra_vale_antes_do_padrao(): void
    {
        $this->depara(TituloPagarPayload::INSUMO, (string) $this->obraB->id, 'SERV-OBB');
        $this->depara(TituloPagarPayload::CAP, '*', '3.1.01');

        $this->assertSame('SERV-OBB', TituloPagarPayload::depara($this->obraB->id)[TituloPagarPayload::INSUMO]);
        $this->assertSame('SERV-PJ', TituloPagarPayload::depara($this->obraA->id)[TituloPagarPayload::INSUMO]);
        $this->assertSame('3.1.01', TituloPagarPayload::depara($this->obraA->id)[TituloPagarPayload::CAP]);
    }

    public function test_dados_faltando_viram_erro_sem_chamar_o_uau(): void
    {
        UauMapeamento::query()->where('tipo', TituloPagarPayload::UNIDADE)->forceDelete();
        $nota = $this->notaComRateio([[$this->obraA, 3000]], aprovada: true, pjSemCodigo: true);

        app(GerarTituloPagar::class)->executar($nota);

        $titulo = TituloPagar::sole();
        $this->assertSame(StatusTituloPagar::Erro, $titulo->status);
        $this->assertStringContainsString('ainda não tem código no UAU', $titulo->uau_erro);
        $this->assertStringContainsString('Unidade do item', $titulo->uau_erro);
        $this->assertSame([], $this->uau->chamadas());
    }

    public function test_com_o_cliente_real_e_a_chave_desligada_fica_pendente_sem_chamar_o_uau(): void
    {
        config(['uau.fake' => false, 'uau.enviar_titulos' => false, 'uau.base_url' => null]);
        Http::preventStrayRequests();
        $nota = $this->notaComRateio([[$this->obraA, 3000]], aprovada: true);

        app(GerarTituloPagar::class)->executar($nota);

        $this->assertFalse(EnviarTituloPagar::habilitado());
        $this->assertSame(StatusTituloPagar::Pendente, TituloPagar::sole()->status);
        $this->assertSame(0, IntegracaoLog::count());
    }

    public function test_reenvio_depois_de_resposta_perdida_encontra_o_processo_e_nao_duplica(): void
    {
        Queue::fake();
        $nota = $this->notaComRateio([[$this->obraA, 3000]], aprovada: true);
        $titulo = app(GerarTituloPagar::class)->executar($nota)->sole();
        $enviar = app(EnviarTituloPagar::class);

        // O UAU gravou, mas a resposta não chegou: simula com um processo já gerado e a tentativa marcada.
        $corpo = TituloPagarPayload::corpo($titulo);
        $numero = $this->uau->gerarProcessoPagamento($corpo)->numero;
        $titulo->forceFill(['uau_tentado_em' => now()])->save();

        $this->assertSame(StatusTituloPagar::Enviado, $enviar->executar($titulo->refresh(), 2));
        $this->assertSame((string) $numero, $titulo->refresh()->uau_processo);
        $this->assertCount(1, $this->uau->chamadas(OperacaoUau::GerarProcessoPagamento), 'só a gravação simulada acima');
        $this->assertCount(1, $this->uau->chamadas(OperacaoUau::ConsultarProcessos));
    }

    public function test_uau_fora_do_ar_marca_a_tentativa_e_a_seguinte_consulta_antes_de_gerar(): void
    {
        Queue::fake();
        $nota = $this->notaComRateio([[$this->obraA, 3000]], aprovada: true);
        $titulo = app(GerarTituloPagar::class)->executar($nota)->sole();
        $this->uau->falharEm(OperacaoUau::GerarProcessoPagamento, new UauIndisponivel('Tempo esgotado.'));
        $enviar = app(EnviarTituloPagar::class);

        try {
            $enviar->executar($titulo);
            $this->fail('devia propagar a indisponibilidade para o job tentar de novo');
        } catch (UauIndisponivel) {
        }

        $this->assertNotNull($titulo->refresh()->uau_tentado_em);
        $this->assertSame(StatusTituloPagar::Enviado, $enviar->executar($titulo, 2));
        $this->assertCount(1, $this->uau->chamadas(OperacaoUau::ConsultarProcessos));
        $this->assertCount(2, $this->uau->chamadas(OperacaoUau::GerarProcessoPagamento));
    }

    public function test_job_marca_erro_sem_retentar_quando_o_uau_recusa(): void
    {
        $this->uau->falharEm(OperacaoUau::GerarProcessoPagamento, new UauRejeitou('Usuário sem acesso à obra.', 400));
        $nota = $this->notaComRateio([[$this->obraA, 3000]], aprovada: true);

        app(GerarTituloPagar::class)->executar($nota);

        $titulo = TituloPagar::sole();
        $this->assertSame(StatusTituloPagar::Erro, $titulo->status);
        $this->assertSame('O UAU recusou: Usuário sem acesso à obra.', $titulo->uau_erro);
        $this->assertNull($titulo->uau_processo);
    }

    public function test_reabertura_recusada_quando_a_competencia_tem_titulo(): void
    {
        $nota = $this->notaComRateio([[$this->obraA, 3000]], aprovada: true);
        app(GerarTituloPagar::class)->executar($nota);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('título(s) a pagar');
        app(ReabrirCompetencia::class)->executar($nota->competencia, 'Erro no cálculo');
    }

    public function test_comando_gera_os_titulos_que_faltam_e_respeita_a_chave(): void
    {
        $nota = $this->notaComRateio([[$this->obraA, 3000]], aprovada: true);

        $this->artisan('uau:enviar-titulos')->assertSuccessful();
        $this->assertSame(StatusTituloPagar::Enviado, TituloPagar::query()->where('nota_fiscal_id', $nota->id)->sole()->status);

        TituloPagar::query()->update(['status' => StatusTituloPagar::Erro->value]);
        Queue::fake();
        $this->artisan('uau:enviar-titulos')->assertSuccessful();
        Queue::assertNothingPushed();
        $this->artisan('uau:enviar-titulos --erros')->assertSuccessful();
        Queue::assertPushed(EnviarTituloPagarUauJob::class, 1);

        config(['uau.fake' => false, 'uau.enviar_titulos' => false]);
        Queue::fake();
        $this->artisan('uau:enviar-titulos --erros')->expectsOutputToContain('desligado')->assertSuccessful();
        Queue::assertNothingPushed();
    }

    private function travarHoje(string $data): void
    {
        $this->travel(0);
        $this->travelTo(CarbonImmutable::parse($data.' 10:00:00'));
    }

    private function depara(string $tipo, string $chave, string $codigo): void
    {
        UauMapeamento::create(['tipo' => $tipo, 'chave_local' => $chave, 'codigo_uau' => $codigo]);
    }

    /**
     * Nota enviada (ou aprovada, sem o evento) de um fechamento da competência
     * 2026-11 aprovada, com o rateio dado: lista de [obra, total líquido].
     *
     * @param  list<array{0: Obra, 1: float|int}>  $rateio
     */
    private function notaComRateio(array $rateio, ?float $liquido = null, bool $aprovada = false, ?Obra $obraPrincipal = null, bool $pjSemCodigo = false): NotaFiscal
    {
        $competencia = Competencia::query()->firstOrCreate(['ano_mes' => '2026-11'], ['status' => StatusCompetencia::Aprovada]);
        $pj = $pjSemCodigo ? PessoaJuridica::factory()->semCodigoUau()->create() : PessoaJuridica::factory()->create();
        $colaborador = Colaborador::factory()->create(['pessoa_juridica_id' => $pj->id, 'obra_id' => ($obraPrincipal ?? $rateio[0][0])->id]);
        $total = array_sum(array_map(fn ($r) => $r[1], $rateio));
        $fechamento = Fechamento::factory()->create([
            'competencia_id' => $competencia->id,
            'colaborador_id' => $colaborador->id,
            'status' => StatusFechamento::AguardandoNota,
            'total_liquido' => $total,
        ]);
        $fechamento->rateios()->delete();

        foreach ($rateio as [$obra, $valor]) {
            $fechamento->rateios()->create([
                'obra_id' => $obra->id, 'percentual' => round($valor / $total * 100, 4),
                'valor_remuneracao' => $valor, 'total_beneficios' => 0, 'total_ajustes' => 0, 'total_liquido' => $valor,
            ]);
        }

        return NotaFiscal::factory()->create([
            'fechamento_id' => $fechamento->id,
            'valor_bruto' => $total,
            'valor_liquido' => $liquido ?? $total,
            'status' => $aprovada ? StatusNota::Aprovada : StatusNota::Enviada,
        ]);
    }
}
