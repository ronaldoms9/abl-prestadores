<?php

namespace App\Integrations\Uau\Mappers;

use App\Integrations\Uau\Data\TipoPessoaUau;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;

/**
 * PF ou PJ local → corpo de Pessoas/GravarPessoa (E2 fatia 4; contrato do
 * Swagger lido em 2026-12-11).
 *
 * Não acessa o banco nem o UAU. Nunca envia login/senha do UAU Web, dados
 * bancários, regime tributário, responsável da PJ ou documentos.
 */
final class PessoaUauPayload
{
    /** intext_pes: 1 interno (funcionário), 2 externo. */
    private const EXTERNO = 2;

    /** status_pes: 1 temporário, 2 confirmado. */
    private const CONFIRMADO = 2;

    /** tipo_tel do UAU: 0 residencial, 1 comercial, 2 celular. */
    private const TEL_RESIDENCIAL = 0;

    private const TEL_COMERCIAL = 1;

    private const TEL_CELULAR = 2;

    /** Primeira linha do dspes_tel_json: a estrutura, como pede o Swagger (método antigo do UAU). */
    private const ESTRUTURA_TELEFONE = [
        'ddd_tel' => 'System.String, mscorlib, Version=4.0.0.0, Culture=neutral, PublicKeyToken=b77a5c561934e089',
        'fone_tel' => 'System.String, mscorlib, Version=4.0.0.0, Culture=neutral, PublicKeyToken=b77a5c561934e089',
        'ram_tel' => 'System.String, mscorlib, Version=4.0.0.0, Culture=neutral, PublicKeyToken=b77a5c561934e089',
        'tipo_tel' => 'System.Byte, mscorlib, Version=4.0.0.0, Culture=neutral, PublicKeyToken=b77a5c561934e089',
        'TipoTel_tel' => 'System.String, mscorlib, Version=4.0.0.0, Culture=neutral, PublicKeyToken=b77a5c561934e089',
        'ExisteTel_tel' => 'System.Boolean, mscorlib, Version=4.0.0.0, Culture=neutral, PublicKeyToken=b77a5c561934e089',
        'Principal_tel' => 'System.Byte, mscorlib, Version=4.0.0.0, Culture=neutral, PublicKeyToken=b77a5c561934e089',
    ];

    /**
     * @param  int|null  $codigo  Código no UAU; null inclui (cod_pes = 0).
     * @param  string  $usuario  usrcad_pes/usralt_pes (config uau.usuario_cadastro).
     * @return array<string, mixed>
     */
    public static function corpo(PessoaFisica|PessoaJuridica $pessoa, ?int $codigo, string $usuario): array
    {
        $codigo ??= 0;
        $fisica = $pessoa->tipoUau() === TipoPessoaUau::Fisica;

        $info = array_filter([
            'cod_pes' => $codigo,
            'nome_pes' => self::texto($pessoa->nomeUau()),
            'tipo_pes' => $pessoa->tipoUau()->value,
            'cpf_pes' => $pessoa->documentoUau(),
            'dtnasc_pes' => $fisica ? $pessoa->nascimento?->format('Y-m-d\T00:00:00') : null,
            'email_pes' => self::texto($pessoa->email),
            'nomefant_pes' => $fisica ? null : self::texto($pessoa->nome_fantasia),
            'inscrmunic_pes' => $fisica ? null : self::texto($pessoa->inscricao_municipal),
            'inscrest_pes' => $fisica ? null : self::texto($pessoa->inscricao_estadual),
            'intext_pes' => self::EXTERNO,
            'usrcad_pes' => $usuario,
            'usralt_pes' => $codigo > 0 ? $usuario : null,
            'status_pes' => self::CONFIRMADO,
            'atinat_pes' => $pessoa->ativo ? 0 : 1,
            'cadastradoprefeituragyn_pes' => false,
            'habilitadoriscosacado_pes' => false,
        ], fn ($valor) => $valor !== null);

        return array_filter([
            'nao_validar_campos_obrigatorios' => false,
            'info_pes' => $info,
            'info_pesfis' => $fisica ? ['cod_pf' => $codigo] : null,
            'infopes_jur' => $fisica ? null : ['cod_pj' => $codigo],
            'info_pesendereco_principal' => self::endereco($pessoa, $codigo),
            'dspes_tel_json' => self::telefones($pessoa),
        ], fn ($valor) => $valor !== null);
    }

    /** @return array<string, mixed>|null */
    private static function endereco(PessoaFisica|PessoaJuridica $pessoa, int $codigo): ?array
    {
        $endereco = $pessoa->endereco;

        if ($endereco === null || $endereco->vazio()) {
            return null;
        }

        return array_filter([
            'CodPes_pend' => $codigo,
            'Tipo_pend' => 0,
            'Endereco_pend' => $endereco->logradouro,
            'NumEnd_pend' => $endereco->numero,
            'ComplEndereco_pend' => $endereco->complemento,
            'Bairro_pend' => $endereco->bairro,
            'Cidade_pend' => $endereco->cidade,
            'UF_pend' => $endereco->uf,
            'CEP_pend' => $endereco->cep,
        ], fn ($valor) => $valor !== null);
    }

    /** O telefone principal no formato antigo: [{"PesTel": [estrutura, telefone]}], como texto JSON. */
    private static function telefones(PessoaFisica|PessoaJuridica $pessoa): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $pessoa->telefone);

        // Com DDI do Brasil, tira o 55 para sobrar DDD + número.
        if (strlen($digitos) > 11 && str_starts_with($digitos, '55')) {
            $digitos = substr($digitos, 2);
        }

        if (strlen($digitos) < 10) {
            return null;
        }

        $numero = substr($digitos, 2);
        $tipo = match (true) {
            strlen($numero) === 9 => self::TEL_CELULAR,
            $pessoa->tipoUau() === TipoPessoaUau::Fisica => self::TEL_RESIDENCIAL,
            default => self::TEL_COMERCIAL,
        };

        return json_encode([['PesTel' => [self::ESTRUTURA_TELEFONE, [
            'ddd_tel' => substr($digitos, 0, 2),
            'fone_tel' => $numero,
            'ram_tel' => '',
            'tipo_tel' => $tipo,
            'TipoTel_tel' => '',
            'ExisteTel_tel' => false,
            'Principal_tel' => 1,
        ]]]], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function texto(?string $valor): ?string
    {
        $valor = trim((string) $valor);

        return $valor === '' ? null : $valor;
    }
}
