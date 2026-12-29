<?php

namespace Tests\Feature\Uau;

use App\Actions\Cadastros\SalvarPessoaFisica;
use App\Actions\Uau\EnviarPessoa;
use App\Actions\Uau\ImportarPessoa;
use App\Enums\EnvioUau;
use App\Enums\TipoChavePix;
use App\Enums\TipoContaBancaria;
use App\Integrations\Uau\Exceptions\UauRejeitou;
use App\Integrations\Uau\OperacaoUau;
use App\Integrations\Uau\UauClient;
use App\Models\IntegracaoLog;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Support\Bancos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\UauSimulado;
use Tests\TestCase;

class DadosBancariosEPixUauTest extends TestCase
{
    use RefreshDatabase, UauSimulado;

    public function test_bancos_formata_e_extrai_codigo(): void
    {
        $this->assertSame('001 - Banco do Brasil', Bancos::formatar(1));
        $this->assertSame('260 - Nubank', Bancos::formatar('260'));
        $this->assertSame('999', Bancos::formatar(999));
        $this->assertSame(1, Bancos::codigo('001 - Banco do Brasil'));
        $this->assertSame(104, Bancos::codigo('104'));
        $this->assertNull(Bancos::codigo('Sem código'));
    }

    public function test_importacao_traz_contas_bancarias_e_chaves_pix_da_pf_e_pj(): void
    {
        $uau = $this->simularUau();
        $uau->definirChavesPix('03174682940', [
            ['chavePix' => 'joao@exemplo.com.br', 'tipoChavePix' => 2, 'chavePixPadrao' => 0, 'ativoInativo' => 0],
            ['chavePix' => '03174682940', 'tipoChavePix' => 0, 'chavePixPadrao' => 1, 'ativoInativo' => 1],
        ]);

        $pjBruta = $uau->pessoaBruta('27543198000106');
        $pjBruta['dadosBancarios'] = [
            ['banco' => 341, 'agencia' => '0001', 'conta' => '12345-6', 'tipo' => 3, 'padrao' => false],
            ['banco' => 260, 'agencia' => '0001', 'conta' => '99999-1', 'tipo' => 2, 'padrao' => true],
        ];
        $uau->definirPessoa($pjBruta);
        $uau->definirChavesPix('27543198000106', [
            ['chavePix' => '27543198000106', 'tipoChavePix' => 0, 'chavePixPadrao' => 0, 'ativoInativo' => 0],
        ]);

        app(ImportarPessoa::class)->executar('03174682940');
        app(ImportarPessoa::class)->executar('27543198000106');

        $pf = PessoaFisica::where('cpf', '03174682940')->with(['dadosBancarios', 'chavesPix'])->firstOrFail();
        $this->assertCount(1, $pf->dadosBancarios);
        $this->assertSame('001 - Banco do Brasil', $pf->dadosBancarios[0]->banco);
        $this->assertSame('1234', $pf->dadosBancarios[0]->agencia);
        $this->assertSame('56789-0', $pf->dadosBancarios[0]->conta);
        $this->assertSame(TipoContaBancaria::Corrente, $pf->dadosBancarios[0]->tipo);
        $this->assertTrue($pf->dadosBancarios[0]->principal);

        $this->assertCount(2, $pf->chavesPix);
        $this->assertSame(TipoChavePix::Email, $pf->chavesPix[0]->tipo);
        $this->assertTrue($pf->chavesPix[0]->principal);
        $this->assertTrue($pf->chavesPix[0]->ativo);
        $this->assertSame(TipoChavePix::Cpf, $pf->chavesPix[1]->tipo);
        $this->assertFalse($pf->chavesPix[1]->principal);
        $this->assertFalse($pf->chavesPix[1]->ativo);

        $pj = PessoaJuridica::where('cnpj', '27543198000106')->with(['dadosBancarios', 'chavesPix'])->firstOrFail();
        $this->assertCount(2, $pj->dadosBancarios);
        $this->assertSame(TipoContaBancaria::Salario, $pj->dadosBancarios[0]->tipo);
        $this->assertSame('341 - Itaú Unibanco', $pj->dadosBancarios[0]->banco);
        $this->assertSame(TipoContaBancaria::Fgts, $pj->dadosBancarios[1]->tipo);
        $this->assertSame('260 - Nubank', $pj->dadosBancarios[1]->banco);
        $this->assertTrue($pj->dadosBancarios[1]->principal);

        $this->assertCount(1, $pj->chavesPix);
        $this->assertSame(TipoChavePix::Cnpj, $pj->chavesPix[0]->tipo);
        $this->assertTrue($pj->chavesPix[0]->principal);
    }

    public function test_falha_ao_consultar_pix_nao_trava_importacao_da_pessoa_nem_das_contas(): void
    {
        $uau = $this->simularUau();
        $uau->falharEm(OperacaoUau::ConsultarChavesPix, new UauRejeitou('Sem permissão no endpoint PIX.', 403));

        app(ImportarPessoa::class)->executar('03174682940');

        $pf = PessoaFisica::where('cpf', '03174682940')->with(['dadosBancarios', 'chavesPix'])->firstOrFail();
        $this->assertCount(1, $pf->dadosBancarios);
        $this->assertCount(0, $pf->chavesPix);
        $this->assertTrue(IntegracaoLog::where('operacao', 'consultar-chaves-pix')->where('status', 'erro')->exists());
    }

    public function test_alterar_conta_ou_pix_marca_pendente_e_envio_espelha_no_uau(): void
    {
        $uau = $this->simularUau();
        app(ImportarPessoa::class)->executar('03174682940');
        $pf = PessoaFisica::where('cpf', '03174682940')->firstOrFail();
        $this->assertSame(EnvioUau::Sincronizada, $pf->uau_envio);

        // Adiciona uma segunda conta (como principal) e uma chave PIX, sem mudar dados pessoais.
        app(SalvarPessoaFisica::class)->executar($pf, [
            'cpf' => $pf->cpf,
            'nome' => $pf->nome,
            'nascimento' => $pf->nascimento?->toDateString(),
            'email' => $pf->email,
            'telefone' => $pf->telefone,
            'endereco' => $pf->endereco?->toArray() ?? [],
            'ativo' => $pf->ativo,
            'bancos' => [
                ['banco' => '001 - Banco do Brasil', 'agencia' => '1234', 'conta' => '56789-0', 'tipo' => 'corrente'],
                ['banco' => '260 - Nubank', 'agencia' => '0001', 'conta' => '88888-2', 'tipo' => 'poupanca'],
            ],
            'principal' => 1,
            'chaves_pix' => [
                ['tipo' => 'email', 'chave' => 'joao.martins@exemplo.com.br', 'ativo' => true],
            ],
            'pix_principal' => 0,
        ]);

        $pf->refresh();
        $this->assertSame(EnvioUau::Pendente, $pf->uau_envio);

        $status = app(EnviarPessoa::class)->executar($pf);
        $this->assertSame(EnvioUau::Sincronizada, $status);

        // Confirma que o UAU simulado recebeu a conta nova, alterou a padrão e cadastrou o PIX.
        $remota = $uau->pessoaPorDocumento('03174682940');
        $this->assertCount(2, $remota->dadosBancarios);
        $nubank = collect($remota->dadosBancarios)->firstWhere('banco', 260);
        $this->assertNotNull($nubank);
        $this->assertTrue($nubank->padrao);

        $pixRemoto = $uau->chavesPixPorDocumento('03174682940');
        $this->assertCount(1, $pixRemoto);
        $this->assertSame('joao.martins@exemplo.com.br', $pixRemoto[0]->chave);

        // Agora remove a primeira conta e a chave PIX e envia novamente.
        app(SalvarPessoaFisica::class)->executar($pf->fresh(), [
            'cpf' => $pf->cpf,
            'nome' => $pf->nome,
            'nascimento' => $pf->nascimento?->toDateString(),
            'email' => $pf->email,
            'telefone' => $pf->telefone,
            'endereco' => $pf->endereco?->toArray() ?? [],
            'ativo' => $pf->ativo,
            'bancos' => [
                ['banco' => '260 - Nubank', 'agencia' => '0001', 'conta' => '88888-2', 'tipo' => 'poupanca'],
            ],
            'principal' => 0,
            'chaves_pix' => [],
        ]);

        app(EnviarPessoa::class)->executar($pf->fresh());

        $remotaDepois = $uau->pessoaPorDocumento('03174682940');
        $this->assertCount(1, $remotaDepois->dadosBancarios);
        $this->assertSame(260, $remotaDepois->dadosBancarios[0]->banco);
        $this->assertCount(0, $uau->chavesPixPorDocumento('03174682940'));
    }

    public function test_uau_client_http_chama_endpoints_de_banco_e_pix_e_oculta_dados_no_log(): void
    {
        config()->set('uau.base_url', 'https://uau.teste/uauAPI/api/v1.0');
        config()->set('uau.login', 'ablapi');
        config()->set('uau.senha', 'segredo');
        config()->set('uau.token_integracao', 'tok-int');
        config()->set('uau.fake', false);

        Http::fake([
            '*/Autenticador/AutenticarUsuario' => Http::response('"tok-sessao"'),
            '*/ChavePix/Pessoas/Consultar/52998224725' => Http::response([
                ['chavePix' => 'ana@exemplo.com', 'tipoChavePix' => 2, 'chavePixPadrao' => 0, 'ativoInativo' => 0],
            ]),
            '*/Pessoas/GravarContaBancaria' => Http::response(['codigoPessoa' => 10, 'banco' => 1, 'agencia' => '1234', 'conta' => '99999-0']),
            '*/Pessoas/AlterarContaPadrao' => Http::response(null),
            '*/Pessoas/ExcluirBancoEContaPorChave' => Http::response(null),
            '*/ChavePix/Pessoas/Cadastrar' => Http::response('"OK"'),
            '*/ChavePix/Pessoas/Atualizar' => Http::response('"OK"'),
            '*/ChavePix/Pessoas/Deletar' => Http::response('"OK"'),
        ]);

        $client = app(UauClient::class);

        $chaves = $client->chavesPixPorDocumento('529.982.247-25');
        $this->assertCount(1, $chaves);
        $this->assertSame('ana@exemplo.com', $chaves[0]->chave);
        $this->assertSame(TipoChavePix::Email, $chaves[0]->tipo);

        $client->gravarContaBancaria(10, 1, '1234', '99999-0', TipoContaBancaria::Salario, true);
        $client->alterarContaPadrao(10, 1, '1234', '99999-0');
        $client->excluirContaBancaria(10, 1, '1234', '99999-0');
        $client->cadastrarChavePix('52998224725', 'ana@exemplo.com', TipoChavePix::Email, true, true);
        $client->atualizarChavePix('52998224725', 'ana@exemplo.com', TipoChavePix::Email, false, false);
        $client->excluirChavePix('52998224725', 'ana@exemplo.com', TipoChavePix::Email);

        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && str_ends_with($r->url(), 'ChavePix/Pessoas/Consultar/52998224725'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'Pessoas/GravarContaBancaria') && $r['tipo'] === 3 && $r['banco'] === 1);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'Pessoas/AlterarContaPadrao') && $r['CodigoBanco'] === 1);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'Pessoas/ExcluirBancoEContaPorChave') && $r['conta'] === '99999-0');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'ChavePix/Pessoas/Cadastrar') && $r['tipoChavePix'] === 2 && $r['chavePixPadrao'] === 0);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'ChavePix/Pessoas/Atualizar') && $r['chavePixPadrao'] === 1 && $r['ativoInativo'] === 1);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'ChavePix/Pessoas/Deletar') && $r['chavePix'] === 'ana@exemplo.com');

        // LGPD: nenhum log em integracao_logs pode vazar conta, agência ou chave PIX.
        $tudo = IntegracaoLog::all()->toJson();
        $this->assertStringNotContainsString('99999-0', $tudo);
        $this->assertStringNotContainsString('ana@exemplo.com', $tudo);
    }
}
