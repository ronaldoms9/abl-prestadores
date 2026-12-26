<?php

namespace Tests\Feature\Uau;

use App\Integrations\Uau\Data\CadastroUau;
use App\Integrations\Uau\Mappers\PessoaUauPayload;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Support\Endereco;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** Corpo de Pessoas/GravarPessoa (E2 fatia 4), ajustado pelo teste no UAU real (E1 fatia 7e). */
class PessoaUauPayloadTest extends TestCase
{
    public function test_pf_nova_vai_com_codigo_zero_e_os_obrigatorios(): void
    {
        CarbonImmutable::setTestNow('2026-12-26 10:00:00');
        $corpo = PessoaUauPayload::corpo($this->pf(), null, 'ABLAPI');

        $this->assertTrue($corpo['nao_validar_campos_obrigatorios'], 'a validação do UAU quebra (D7e.4)');
        $this->assertSame([
            'cod_pes' => 0,
            'nome_pes' => 'Maria da Silva',
            'tipo_pes' => 0,
            'cpf_pes' => '52998224725',
            'dtnasc_pes' => '1990-03-15T00:00:00',
            'email_pes' => 'maria@example.com',
            'intext_pes' => 2,
            'usrcad_pes' => 'ABLAPI',
            'status_pes' => 2,
            'atinat_pes' => 0,
            'dataalt_pes' => '2026-12-26T10:00:00',
            'cadastradoprefeituragyn_pes' => false,
            'habilitadoriscosacado_pes' => false,
        ], $corpo['info_pes']);
        $this->assertSame(['cod_pf' => 0], $corpo['info_pesfis']);
        $this->assertArrayNotHasKey('infopes_jur', $corpo);
        $this->assertSame([
            'CodPes_pend' => 0, 'Tipo_pend' => 0, 'Endereco_pend' => 'Rua 1', 'NumEnd_pend' => '10',
            'Cidade_pend' => 'Goiânia', 'UF_pend' => 'GO', 'CEP_pend' => '74805000',
        ], $corpo['info_pesendereco_principal']);
    }

    public function test_alteracao_devolve_o_cadastro_do_uau_e_troca_so_os_campos_do_sistema(): void
    {
        CarbonImmutable::setTestNow('2026-12-26 10:00:00');
        $pf = $this->pf(['email' => null, 'telefone' => null, 'endereco' => null, 'ativo' => false]);

        $corpo = PessoaUauPayload::corpo($pf, $this->cadastro(), 'ABLAPI');
        $info = $corpo['info_pes'];

        $this->assertSame(18000, $info['cod_pes']);
        $this->assertSame('Maria da Silva', $info['nome_pes']);
        $this->assertSame('', $info['email_pes'], 'vazio no sistema limpa no UAU (D7e.3)');
        $this->assertSame('1990-03-15T00:00:00', $info['dtnasc_pes']);
        $this->assertSame(1, $info['atinat_pes']);
        $this->assertSame(1, $info['status_pes'], 'o status segue o UAU (D7e.6)');
        $this->assertSame('OUTRO', $info['usrcad_pes']);
        $this->assertSame('2019-09-25T00:00:00', $info['dtcad_pes']);
        $this->assertSame('NOME FANTASIA DO UAU', $info['nomefant_pes'], 'campo que a PF não tem fica como no UAU');
        $this->assertSame(1, $info['anexos_pes']);
        $this->assertSame('ABLAPI', $info['usralt_pes']);
        $this->assertSame('2026-12-26T10:00:00', $info['dataalt_pes']);
        $this->assertArrayNotHasKey('senha_pes', $info);
        $this->assertArrayNotHasKey('login_pes', $info);
        $this->assertArrayNotHasKey('bloqueiolgpd_pes', $info, 'campo da consulta fora do Swagger da gravação');
        $this->assertArrayNotHasKey('matricula_pes', $info, 'o texto "null" da consulta é nulo');

        $this->assertArrayNotHasKey('info_pesfis', $corpo, 'sem o bloco, o UAU mantém os dados da PF (D7e.5)');
        $this->assertSame($this->cadastro()->enderecos[0], $corpo['info_pesendereco_principal'], 'sem endereço no sistema, vai o do UAU');
        $this->assertSame('Tipo 1', $corpo['infopesendereco_cobranca']['Endereco_pend']);
        $this->assertArrayNotHasKey('infopesendereco_comercial', $corpo, 'o comercial vazio não vai');
        $this->assertSame([['62', '32125555', 1]], $this->telefones($corpo), 'sem telefone no sistema, ficam os do UAU');
    }

    public function test_telefone_do_sistema_entra_como_principal_e_substitui_o_que_ele_tinha_enviado(): void
    {
        $retrato = ['telefone' => '62988887777'];

        $corpo = PessoaUauPayload::corpo($this->pf(['telefone' => '(62) 99999-1234']), $this->cadastro(telefones: [
            ['ddd_tel' => '62', 'fone_tel' => '988887777', 'ram_tel' => '', 'tipo_tel' => 2, 'Principal_tel' => 1],
            ['ddd_tel' => '62', 'fone_tel' => '32125555', 'ram_tel' => '', 'tipo_tel' => 1, 'Principal_tel' => 0],
        ]), 'U', $retrato);

        $this->assertSame([['62', '999991234', 1], ['62', '32125555', 0]], $this->telefones($corpo),
            'o antigo do sistema sai, o do UAU fica, o novo é o principal (D7e.7)');
    }

    public function test_telefone_igual_ao_do_uau_nao_duplica(): void
    {
        $corpo = PessoaUauPayload::corpo($this->pf(['telefone' => '(62) 3212-5555']), $this->cadastro(), 'U');

        $this->assertSame([['62', '32125555', 1]], $this->telefones($corpo));
    }

    public function test_endereco_do_sistema_vai_por_cima_e_os_codigos_so_ficam_no_mesmo_lugar(): void
    {
        $mesmo = new Endereco(logradouro: 'Rua do UAU', numero: '20', bairro: 'Centro', cidade: 'Goiânia', uf: 'GO', cep: '74000000');
        $corpo = PessoaUauPayload::corpo($this->pf(['endereco' => $mesmo]), $this->cadastro(), 'U');
        $this->assertSame('20', $corpo['info_pesendereco_principal']['NumEnd_pend']);
        $this->assertSame('', $corpo['info_pesendereco_principal']['ComplEndereco_pend']);
        $this->assertSame(3007, $corpo['info_pesendereco_principal']['NumCid_pend'], 'mesma rua, bairro e cidade: os códigos ficam');
        $this->assertSame(1, $corpo['info_pesendereco_principal']['Proprio_pend']);

        $outro = new Endereco(logradouro: 'Avenida Nova', numero: '5', bairro: 'Centro', cidade: 'Goiânia', uf: 'GO', cep: '74000000');
        $corpo = PessoaUauPayload::corpo($this->pf(['endereco' => $outro]), $this->cadastro(), 'U');
        $this->assertSame('Avenida Nova', $corpo['info_pesendereco_principal']['Endereco_pend']);
        foreach (['NumCid_pend', 'NumBrr_pend', 'NumLogr_pend'] as $codigo) {
            $this->assertArrayNotHasKey($codigo, $corpo['info_pesendereco_principal'], 'outro logradouro: o código antigo não vale');
        }
    }

    public function test_pj_na_alteracao_leva_fantasia_e_inscricoes_e_sem_dados_que_nao_sao_do_uau(): void
    {
        $pj = PessoaJuridica::factory()->make([
            'cnpj' => '11222333000181', 'razao_social' => 'Alfa Engenharia Ltda', 'nome_fantasia' => 'Alfa',
            'inscricao_municipal' => '123', 'inscricao_estadual' => null, 'regime_tributario' => 'simples',
            'email' => null, 'telefone' => '(62) 3212-4567', 'endereco' => null, 'ativo' => true,
        ]);

        $corpo = PessoaUauPayload::corpo($pj, $this->cadastro(['tipo_pes' => 1, 'cpf_pes' => '11222333000181']), 'ABLAPI');
        $json = json_encode($corpo);

        $this->assertSame(1, $corpo['info_pes']['tipo_pes']);
        $this->assertSame('Alfa Engenharia Ltda', $corpo['info_pes']['nome_pes']);
        $this->assertSame('Alfa', $corpo['info_pes']['nomefant_pes']);
        $this->assertSame('123', $corpo['info_pes']['inscrmunic_pes']);
        $this->assertSame('', $corpo['info_pes']['inscrest_pes'], 'vazia no sistema limpa no UAU');
        $this->assertArrayNotHasKey('infopes_jur', $corpo, 'na alteração o bloco da PJ não vai (D7e.5)');
        $this->assertSame(1, json_decode($corpo['dspes_tel_json'], true)[0]['PesTel'][1]['tipo_tel'], 'fixo de PJ é comercial');

        foreach (['senha_pes', 'login_pes', 'simples', 'regime', 'banco', 'responsavel'] as $nunca) {
            $this->assertStringNotContainsString($nunca, $json);
        }
    }

    public function test_pj_nova_vai_com_o_bloco_da_pj(): void
    {
        $pj = PessoaJuridica::factory()->make(['cnpj' => '11222333000181', 'razao_social' => 'Alfa Ltda', 'telefone' => null, 'endereco' => null]);

        $corpo = PessoaUauPayload::corpo($pj, null, 'U');

        $this->assertSame(['cod_pj' => 0], $corpo['infopes_jur']);
        $this->assertArrayNotHasKey('info_pesfis', $corpo);
        $this->assertArrayNotHasKey('info_pesendereco_principal', $corpo, 'sem endereço, o bloco não vai');
    }

    public function test_telefone_vai_no_formato_antigo_com_a_linha_de_estrutura(): void
    {
        $tel = json_decode(PessoaUauPayload::corpo($this->pf(), null, 'u')['dspes_tel_json'], true);

        $linhas = $tel[0]['PesTel'];
        $this->assertCount(2, $linhas);
        $this->assertStringStartsWith('System.String', $linhas[0]['ddd_tel'], 'a primeira linha é a estrutura');
        $this->assertSame(['ddd_tel' => '62', 'fone_tel' => '999991234', 'ram_tel' => '', 'tipo_tel' => 2,
            'TipoTel_tel' => '', 'ExisteTel_tel' => false, 'Principal_tel' => 1], $linhas[1]);
    }

    public function test_inclusao_sem_telefone_valido_nao_leva_telefones(): void
    {
        $this->assertArrayNotHasKey('dspes_tel_json', PessoaUauPayload::corpo($this->pf(['telefone' => '1234']), null, 'u'));
    }

    public function test_cadastro_lido_ignora_texto_null_linhas_vazias_e_marca_acesso_ao_uau_web(): void
    {
        $cadastro = CadastroUau::deLinhas(7, ['cod_pes' => 7, 'Login_pes' => 'fornecedor', 'Senha_pes' => 'x', 'Email_pes' => 'null'], [
            ['CodPes_pend' => 7, 'Tipo_pend' => 2, 'Endereco_pend' => 'null', 'TipoEndEmp_pend' => 0],
        ], [['pes_tel' => 7, 'fone_tel' => '', 'ddd_tel' => '62']]);

        $this->assertTrue($cadastro->temAcessoUauWeb);
        $this->assertSame(['cod_pes' => 7], $cadastro->pessoa, 'sem login, senha nem "null"');
        $this->assertSame([], $cadastro->enderecos);
        $this->assertSame([], $cadastro->telefones);
    }

    /** No formato das consultas por código do UAU (amostra de 26/12/2026, com dados fictícios). */
    private function cadastro(array $pessoa = [], ?array $telefones = null): CadastroUau
    {
        return CadastroUau::deLinhas(18000, $pessoa + [
            'cod_pes' => 18000, 'nome_pes' => 'NOME NO UAU', 'tipo_pes' => 0, 'cpf_pes' => '52998224725',
            'dtcad_pes' => '2019-09-25T00:00:00', 'dtnasc_pes' => 'null', 'IntExt_pes' => 2, 'UsrCad_pes' => 'OUTRO',
            'UsrAlt_pes' => 'OUTRO', 'Status_pes' => 1, 'Tratamento_pes' => '', 'Email_pes' => 'antigo@example.com',
            'EndWWW_pes' => '', 'Matricula_Pes' => 'null', 'AtInat_pes' => 0, 'DataAlt_pes' => '2022-04-14T00:00:00',
            'NomeFant_Pes' => 'NOME FANTASIA DO UAU', 'Anexos_pes' => 1, 'InscrMunic_pes' => '', 'inscrest_pes' => '',
            'Login_pes' => '', 'Senha_pes' => '', 'CadastradoPrefeituraGyn_pes' => false,
            'HabilitadoRiscoSacado_pes' => false, 'BloqueioLgpd_Pes' => 0, 'Renda' => 'null',
        ], [
            ['CodPes_pend' => 18000, 'Tipo_pend' => 0, 'Endereco_pend' => 'RUA DO UAU', 'Bairro_pend' => 'CENTRO', 'Cidade_pend' => 'GOIÂNIA',
                'UF_pend' => 'GO', 'CEP_pend' => '74000000', 'NumEnd_pend' => '1', 'ComplEndereco_pend' => 'null', 'Proprio_pend' => 1,
                'NumCid_pend' => 3007, 'NumBrr_pend' => 36297, 'NumLogr_pend' => 368816],
            ['CodPes_pend' => 18000, 'Tipo_pend' => 1, 'Endereco_pend' => 'Tipo 1', 'Cidade_pend' => 'GOIÂNIA', 'UF_pend' => 'GO'],
            ['CodPes_pend' => 18000, 'Tipo_pend' => 2, 'Endereco_pend' => 'null', 'TipoEndEmp_pend' => 0],
        ], $telefones ?? [['pes_tel' => 18000, 'fone_tel' => '32125555', 'ddd_tel' => '62', 'ram_tel' => '', 'tipo_tel' => 1, 'Principal_tel' => 1]]);
    }

    /** @return list<array{0: string, 1: string, 2: int}> DDD, número e principal, sem a linha de estrutura. */
    private function telefones(array $corpo): array
    {
        return array_map(fn ($t) => [$t['ddd_tel'], $t['fone_tel'], $t['Principal_tel']],
            array_slice(json_decode($corpo['dspes_tel_json'], true)[0]['PesTel'], 1));
    }

    private function pf(array $extra = []): PessoaFisica
    {
        return PessoaFisica::factory()->make([
            'cpf' => '52998224725',
            'nome' => 'Maria da Silva',
            'nascimento' => CarbonImmutable::parse('1990-03-15'),
            'email' => 'maria@example.com',
            'telefone' => '(62) 99999-1234',
            'endereco' => new Endereco(logradouro: 'Rua 1', numero: '10', cidade: 'Goiânia', uf: 'GO', cep: '74805000'),
            'ativo' => true,
            ...$extra,
        ]);
    }
}
