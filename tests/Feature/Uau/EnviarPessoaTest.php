<?php

namespace Tests\Feature\Uau;

use App\Actions\Uau\EnviarPessoa;
use App\Actions\Uau\ImportarPessoa;
use App\Enums\DirecaoIntegracao;
use App\Enums\EnvioUau;
use App\Enums\ResultadoImportacao;
use App\Integrations\Uau\Exceptions\UauIndisponivel;
use App\Integrations\Uau\Exceptions\UauRejeitou;
use App\Integrations\Uau\FakeUauClient;
use App\Integrations\Uau\Jobs\EnviarPessoaUauJob;
use App\Integrations\Uau\OperacaoUau;
use App\Integrations\Uau\RegistroIntegracao;
use App\Integrations\Uau\UauGateway;
use App\Models\IntegracaoLog;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\UauSimulado;
use Tests\TestCase;

/** Algoritmo do envio de PF e PJ ao UAU (E2 fatia 4, D4.5), sempre com o UAU simulado. */
class EnviarPessoaTest extends TestCase
{
    use RefreshDatabase, UauSimulado;

    private FakeUauClient $uau;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uau = $this->simularUau();
    }

    public function test_inclui_pessoa_que_o_uau_nao_tem_e_guarda_o_codigo(): void
    {
        $pf = PessoaFisica::factory()->create(['cpf' => '11144477735', 'nome' => 'Joana Prado', 'uau_codigo' => null]);

        $this->assertSame(EnvioUau::Sincronizada, $this->enviar($pf));

        $pf->refresh();
        $this->assertSame(900001, $pf->uau_codigo);
        $this->assertSame(EnvioUau::Sincronizada, $pf->uau_envio);
        $this->assertSame('Joana Prado', $pf->uau_retrato['nome']);
        $this->assertNotNull($pf->sincronizado_em);

        $gravacao = $this->uau->chamadas(OperacaoUau::GravarPessoa);
        $this->assertCount(1, $gravacao);
        $this->assertSame(0, $gravacao[0]['argumentos']['info_pes']['cod_pes'], 'inclusão');
        $this->assertSame('Joana Prado', $this->uau->pessoaPorDocumento('11144477735')?->nome, 'o UAU simulado passa a ter a pessoa');

        $log = IntegracaoLog::where('operacao', OperacaoUau::GravarPessoa->value)->sole();
        $this->assertSame(DirecaoIntegracao::Saida, $log->direcao);
        $this->assertSame('pessoa-fisica', $log->entidade_type);
    }

    public function test_altera_pessoa_vinda_do_uau_com_o_codigo_dela(): void
    {
        $pf = $this->importada('52998224725');
        $pf->update(['nome' => 'Mariana Alves Ribeiro Souza']);

        $this->assertSame(EnvioUau::Sincronizada, $this->enviar($pf));

        $corpo = $this->uau->chamadas(OperacaoUau::GravarPessoa)[0]['argumentos'];
        $this->assertSame(1001, $corpo['info_pes']['cod_pes']);
        $this->assertSame('Mariana Alves Ribeiro Souza', $corpo['info_pes']['nome_pes']);
        $this->assertSame('Mariana Alves Ribeiro Souza', $pf->refresh()->uau_retrato['nome']);
    }

    public function test_alteracao_le_o_cadastro_do_uau_e_devolve_o_que_o_sistema_nao_conhece(): void
    {
        config(['uau.usuario_cadastro' => null, 'uau.login' => 'apiuser']);
        $pf = $this->importada('52998224725');
        $pf->update(['email' => 'novo@example.com']);

        $this->assertSame(EnvioUau::Sincronizada, $this->enviar($pf));

        $this->assertCount(1, $this->uau->chamadas(OperacaoUau::CadastroPessoa), 'lê antes de alterar (D7e.2)');
        $corpo = $this->uau->chamadas(OperacaoUau::GravarPessoa)[0]['argumentos'];
        $this->assertTrue($corpo['nao_validar_campos_obrigatorios']);
        $this->assertSame('novo@example.com', $corpo['info_pes']['email_pes']);
        $this->assertArrayNotHasKey('info_pesfis', $corpo, 'os dados da PF ficam como no UAU');
        $this->assertNotEmpty($corpo['info_pes']['dataalt_pes']);
        $this->assertSame('APIUSER', $corpo['info_pes']['usralt_pes'], 'o login da API, em maiúsculas (P36)');
    }

    public function test_retrato_com_as_chaves_em_outra_ordem_nao_e_conflito(): void
    {
        $pf = $this->importada('52998224725');
        // Como o MySQL devolve a coluna JSON: chaves reordenadas.
        $retrato = $pf->uau_retrato;
        $retrato['endereco'] = array_reverse($retrato['endereco'] ?? ['uf' => 'GO', 'cidade' => 'Goiânia'], true);
        $pf->forceFill(['uau_retrato' => array_reverse($retrato, true)])->saveQuietly();
        $pf->update(['email' => 'novo@example.com']);

        $this->assertSame(EnvioUau::Sincronizada, $this->enviar($pf->refresh()));
        $this->assertCount(1, $this->uau->chamadas(OperacaoUau::GravarPessoa));
    }

    public function test_pessoa_com_acesso_ao_uau_web_nao_e_gravada(): void
    {
        $pf = $this->importada('52998224725');
        $this->uau->definirPessoa(['loguinUauWeb' => 'fornecedor1'] + $this->uau->pessoaBruta('52998224725'));
        $pf->update(['email' => 'novo@example.com']);

        $this->assertSame(EnvioUau::Erro, $this->enviar($pf));

        $this->assertSame([], $this->uau->chamadas(OperacaoUau::GravarPessoa), 'gravar apagaria o login (D7e.9)');
        $this->assertStringContainsString('UAU Web', $pf->refresh()->uau_envio_erro);
    }

    public function test_sem_diferenca_nao_grava(): void
    {
        $pf = $this->importada('52998224725');

        $this->assertSame(EnvioUau::Sincronizada, $this->enviar($pf));
        $this->assertSame([], $this->uau->chamadas(OperacaoUau::GravarPessoa));
    }

    public function test_diferenca_so_de_maiusculas_feita_pelo_uau_nao_e_conflito(): void
    {
        $pf = $this->importada('52998224725');
        $this->uau->definirPessoa(['nomePessoa' => 'MARIANA ALVES RIBEIRO'] + $this->dadosUau('pessoas/52998224725.json'));
        $pf->update(['email' => 'mariana@nova.com.br']);

        $this->assertSame(EnvioUau::Sincronizada, $this->enviar($pf));
        $this->assertCount(1, $this->uau->chamadas(OperacaoUau::GravarPessoa));
    }

    public function test_alterada_no_uau_depois_da_sincronizacao_para_em_conflito(): void
    {
        $pf = $this->importada('52998224725');
        $this->uau->definirPessoa(['email' => 'outro@uau.com.br'] + $this->dadosUau('pessoas/52998224725.json'));
        $pf->update(['nome' => 'Mariana Ribeiro']);

        $this->assertSame(EnvioUau::Conflito, $this->enviar($pf));

        $pf->refresh();
        $this->assertSame([], $this->uau->chamadas(OperacaoUau::GravarPessoa), 'não envia');
        $this->assertSame(1001, $pf->uau_conflito['codigo']);
        $this->assertEqualsCanonicalizing(['nome', 'email'], $pf->uau_conflito['campos']);
        $this->assertSame('outro@uau.com.br', $pf->uau_conflito['uau']['email']);
        $this->assertSame('Mariana Ribeiro', $pf->uau_conflito['sistema']['nome']);
    }

    public function test_sem_retrato_usa_a_data_de_alteracao_do_uau(): void
    {
        $pf = $this->importada('52998224725');
        $pf->forceFill(['uau_retrato' => null, 'uau_alterado_em' => '2026-08-01 00:00:00', 'nome' => 'Outra'])->saveQuietly();

        $this->assertSame(EnvioUau::Conflito, $this->enviar($pf), 'o UAU alterou em 2026-09-01');

        $pf->forceFill(['uau_envio' => null, 'uau_alterado_em' => '2026-09-01 08:30:00'])->saveQuietly();
        $this->assertSame(EnvioUau::Sincronizada, $this->enviar($pf->refresh()));
    }

    public function test_criada_aqui_e_ja_existente_no_uau_vira_conflito_sem_ligar_o_codigo(): void
    {
        $pf = PessoaFisica::factory()->create(['cpf' => '52998224725', 'nome' => 'Mariana Alves Ribeiro', 'uau_codigo' => null]);

        $this->assertSame(EnvioUau::Conflito, $this->enviar($pf));

        $pf->refresh();
        $this->assertNull($pf->uau_codigo);
        $this->assertSame(1001, $pf->uau_conflito['codigo']);
        $this->assertStringContainsString('já existe no UAU', $pf->uau_conflito['motivo']);
        $this->assertSame([], $this->uau->chamadas(OperacaoUau::GravarPessoa));
    }

    public function test_com_codigo_que_o_uau_nao_encontra_vira_erro_sem_incluir_outra(): void
    {
        $pf = PessoaFisica::factory()->create(['cpf' => '11144477735', 'uau_codigo' => 4242]);

        $this->assertSame(EnvioUau::Erro, $this->enviar($pf));
        $this->assertStringContainsString('não encontra mais', $pf->refresh()->uau_envio_erro);
        $this->assertSame([], $this->uau->chamadas(OperacaoUau::GravarPessoa));
    }

    public function test_codigo_diferente_no_uau_vira_erro(): void
    {
        $pf = PessoaFisica::factory()->create(['cpf' => '52998224725', 'uau_codigo' => 7]);

        $this->assertSame(EnvioUau::Erro, $this->enviar($pf));
        $this->assertStringContainsString('código 1001', $pf->refresh()->uau_envio_erro);
    }

    public function test_retentativa_depois_de_timeout_na_releitura_nao_inclui_de_novo(): void
    {
        $uau = new FakeQueCaiNaReleitura(app(RegistroIntegracao::class), config('uau.fake_fixtures'));
        $this->app->instance(UauGateway::class, $uau);
        $pf = PessoaFisica::factory()->create(['cpf' => '11144477735', 'uau_codigo' => null]);

        try {
            $this->enviar($pf);
            $this->fail('a releitura devia ter falhado');
        } catch (UauIndisponivel) {
        }

        $this->assertSame(900001, $pf->refresh()->uau_codigo, 'o código ficou gravado antes da releitura');

        $this->assertSame(EnvioUau::Sincronizada, $this->enviar($pf, tentativa: 2));
        $this->assertCount(1, $uau->chamadas(OperacaoUau::GravarPessoa), 'uma inclusão só');
        $this->assertSame(900001, $pf->refresh()->uau_codigo);
    }

    public function test_pj_e_incluida_com_o_bloco_de_pessoa_juridica(): void
    {
        $pj = PessoaJuridica::factory()->create(['cnpj' => '11222333000181', 'razao_social' => 'Alfa Ltda', 'uau_codigo' => null]);

        $this->assertSame(EnvioUau::Sincronizada, $this->enviar($pj));

        $corpo = $this->uau->chamadas(OperacaoUau::GravarPessoa)[0]['argumentos'];
        $this->assertSame(1, $corpo['info_pes']['tipo_pes']);
        $this->assertSame(['cod_pj' => 0], $corpo['infopes_jur']);
        $this->assertNotNull($pj->refresh()->uau_codigo);
    }

    public function test_com_o_cliente_real_e_a_chave_desligada_nao_chama_o_uau(): void
    {
        config(['uau.fake' => false, 'uau.gravar_pessoas' => false, 'uau.base_url' => null]);
        Http::preventStrayRequests();
        $pf = PessoaFisica::factory()->create(['cpf' => '11144477735']);

        $this->assertFalse(EnviarPessoa::habilitada());
        $this->assertSame(EnvioUau::Pendente, app(EnviarPessoa::class)->executar($pf));
        $this->assertSame(EnvioUau::Pendente, $pf->refresh()->uau_envio);
        $this->assertSame(0, IntegracaoLog::count());
    }

    public function test_job_marca_erro_sem_retentar_quando_o_uau_recusa(): void
    {
        $this->uau->falharEm(OperacaoUau::GravarPessoa, new UauRejeitou('CEP inválido.', 200));
        $pf = PessoaFisica::factory()->create(['cpf' => '11144477735', 'uau_codigo' => null]);

        EnviarPessoaUauJob::dispatch('pessoa-fisica', $pf->id);

        $pf->refresh();
        $this->assertSame(EnvioUau::Erro, $pf->uau_envio);
        $this->assertSame('O UAU recusou: CEP inválido.', $pf->uau_envio_erro);
        $this->assertNull($pf->uau_codigo);
    }

    public function test_job_marca_erro_quando_o_uau_nao_responde(): void
    {
        $this->uau->falharEm(OperacaoUau::PessoaPorDocumento, new UauIndisponivel('Tempo esgotado.'));
        $pf = PessoaFisica::factory()->create(['cpf' => '11144477735']);

        try {
            EnviarPessoaUauJob::dispatch('pessoa-fisica', $pf->id);
        } catch (UauIndisponivel) {
            // Na fila sync o erro sobe depois de marcar a pessoa; no Horizon, o worker tenta de novo.
        }

        $this->assertSame(EnvioUau::Erro, $pf->refresh()->uau_envio);
        $this->assertStringContainsString('não respondeu', $pf->uau_envio_erro);
    }

    public function test_conciliacao_nao_sobrescreve_pessoa_com_envio_pendente(): void
    {
        $pf = $this->importada('52998224725');
        $pf->forceFill(['nome' => 'Nome local ainda não enviado', 'uau_envio' => EnvioUau::Pendente])->saveQuietly();

        $resultado = app(ImportarPessoa::class)->executar('52998224725');

        $this->assertSame(ResultadoImportacao::EnvioPendente, $resultado->resultado);
        $this->assertSame('Nome local ainda não enviado', $pf->refresh()->nome);
        $this->assertSame(EnvioUau::Pendente, $pf->uau_envio);
    }

    public function test_importacao_grava_o_retrato_e_a_data_de_alteracao_do_uau(): void
    {
        $pf = $this->importada('52998224725');

        $this->assertSame(EnvioUau::Sincronizada, $pf->uau_envio);
        $this->assertSame('Mariana Alves Ribeiro', $pf->uau_retrato['nome']);
        $this->assertSame('62991234567', $pf->uau_retrato['telefone']);
        $this->assertSame('2026-09-01 08:30', $pf->uau_alterado_em->format('Y-m-d H:i'));
    }

    private function importada(string $documento): PessoaFisica
    {
        return app(ImportarPessoa::class)->executar($documento)->pessoa->refresh();
    }

    private function enviar(PessoaFisica|PessoaJuridica $pessoa, int $tentativa = 1): EnvioUau
    {
        return app(EnviarPessoa::class)->executar($pessoa->refresh(), $tentativa);
    }
}

/** UAU simulado que cai na segunda consulta: a releitura logo depois da inclusão. */
class FakeQueCaiNaReleitura extends FakeUauClient
{
    private static int $consultas = 0;

    public function pessoaPorDocumento(string $documento): ?\App\Integrations\Uau\Data\PessoaUau
    {
        if (++self::$consultas === 2) {
            throw new UauIndisponivel('Tempo esgotado.');
        }

        return parent::pessoaPorDocumento($documento);
    }
}
