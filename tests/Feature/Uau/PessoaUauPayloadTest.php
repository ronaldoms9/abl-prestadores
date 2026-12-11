<?php

namespace Tests\Feature\Uau;

use App\Integrations\Uau\Mappers\PessoaUauPayload;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Support\Endereco;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** Corpo de Pessoas/GravarPessoa (E2 fatia 4), conforme o Swagger lido em 2026-12-11. */
class PessoaUauPayloadTest extends TestCase
{
    public function test_pf_nova_vai_com_codigo_zero_e_os_obrigatorios(): void
    {
        $corpo = PessoaUauPayload::corpo($this->pf(), null, 'ablapi');

        $this->assertFalse($corpo['nao_validar_campos_obrigatorios']);
        $this->assertSame([
            'cod_pes' => 0,
            'nome_pes' => 'Maria da Silva',
            'tipo_pes' => 0,
            'cpf_pes' => '52998224725',
            'dtnasc_pes' => '1990-03-15T00:00:00',
            'email_pes' => 'maria@example.com',
            'intext_pes' => 2,
            'usrcad_pes' => 'ablapi',
            'status_pes' => 2,
            'atinat_pes' => 0,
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

    public function test_alteracao_leva_o_codigo_e_o_usuario_da_alteracao(): void
    {
        $corpo = PessoaUauPayload::corpo($this->pf(['ativo' => false]), 1001, 'ablapi');

        $this->assertSame(1001, $corpo['info_pes']['cod_pes']);
        $this->assertSame('ablapi', $corpo['info_pes']['usralt_pes']);
        $this->assertSame(1, $corpo['info_pes']['atinat_pes'], 'inativa');
        $this->assertSame(['cod_pf' => 1001], $corpo['info_pesfis']);
        $this->assertSame(1001, $corpo['info_pesendereco_principal']['CodPes_pend']);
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

    public function test_pj_vai_com_fantasia_e_inscricoes_e_sem_dados_que_nao_sao_do_uau(): void
    {
        $pj = PessoaJuridica::factory()->make([
            'cnpj' => '11222333000181', 'razao_social' => 'Alfa Engenharia Ltda', 'nome_fantasia' => 'Alfa',
            'inscricao_municipal' => '123', 'inscricao_estadual' => null, 'regime_tributario' => 'simples',
            'email' => null, 'telefone' => '(62) 3212-4567', 'endereco' => null, 'ativo' => true,
        ]);

        $corpo = PessoaUauPayload::corpo($pj, 2001, 'ablapi');
        $json = json_encode($corpo);

        $this->assertSame(1, $corpo['info_pes']['tipo_pes']);
        $this->assertSame('Alfa', $corpo['info_pes']['nomefant_pes']);
        $this->assertSame('123', $corpo['info_pes']['inscrmunic_pes']);
        $this->assertArrayNotHasKey('inscrest_pes', $corpo['info_pes']);
        $this->assertArrayNotHasKey('dtnasc_pes', $corpo['info_pes']);
        $this->assertSame(['cod_pj' => 2001], $corpo['infopes_jur']);
        $this->assertArrayNotHasKey('info_pesfis', $corpo);
        $this->assertArrayNotHasKey('info_pesendereco_principal', $corpo, 'sem endereço, o bloco não vai');
        $this->assertSame(1, json_decode($corpo['dspes_tel_json'], true)[0]['PesTel'][1]['tipo_tel'], 'fixo de PJ é comercial');

        foreach (['senha_pes', 'login_pes', 'simples', 'regime', 'banco', 'responsavel'] as $nunca) {
            $this->assertStringNotContainsString($nunca, $json);
        }
    }

    public function test_sem_telefone_valido_o_campo_nao_vai(): void
    {
        $this->assertArrayNotHasKey('dspes_tel_json', PessoaUauPayload::corpo($this->pf(['telefone' => '1234']), null, 'u'));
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
