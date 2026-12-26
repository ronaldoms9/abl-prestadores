<?php

namespace App\Integrations\Uau\Mappers;

use App\Integrations\Uau\Data\CadastroUau;
use App\Integrations\Uau\Data\TipoPessoaUau;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use Carbon\CarbonImmutable;

/**
 * PF ou PJ local → corpo de Pessoas/GravarPessoa (E2 fatia 4; contrato do
 * Swagger lido em 2026-12-11; ajustado pelo teste no UAU real, E1 fatia 7e).
 *
 * Não acessa o banco nem o UAU. Nunca envia login/senha do UAU Web, dados
 * bancários, regime tributário, responsável da PJ ou documentos.
 */
final class PessoaUauPayload
{
    /** intext_pes: 1 interno (funcionário), 2 externo. */
    private const EXTERNO = 2;

    /**
     * A validação do UAU quebra em cadastros que já existem (HTTP 500 com o sexo
     * da PF vazio; recusa da nação sem UF), no teste de 26/12/2026 (D7e.4).
     */
    private const SEM_VALIDACAO_DO_UAU = true;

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
     * Inclusão (sem $atual): o corpo da E2-6. Alteração: o cadastro lido do UAU
     * com só os campos do sistema trocados (E1 fatia 7e, D7e.2 a D7e.8).
     *
     * @param  CadastroUau|null  $atual  O cadastro no UAU; null inclui (cod_pes = 0).
     * @param  string  $usuario  usrcad_pes/usralt_pes: o login da API (P36).
     * @param  array<string, mixed>|null  $retrato  O retrato da última sincronização (uau_retrato), para saber qual telefone o sistema tinha enviado.
     * @return array<string, mixed>
     */
    public static function corpo(PessoaFisica|PessoaJuridica $pessoa, ?CadastroUau $atual, string $usuario, ?array $retrato = null): array
    {
        return $atual === null
            ? self::inclusao($pessoa, $usuario)
            : self::alteracao($pessoa, $atual, $usuario, $retrato);
    }

    /** @return array<string, mixed> */
    private static function inclusao(PessoaFisica|PessoaJuridica $pessoa, string $usuario): array
    {
        $fisica = $pessoa->tipoUau() === TipoPessoaUau::Fisica;

        $info = array_filter([
            'cod_pes' => 0,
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
            'status_pes' => self::CONFIRMADO,
            'atinat_pes' => $pessoa->ativo ? 0 : 1,
            'dataalt_pes' => self::agora(),
            'cadastradoprefeituragyn_pes' => false,
            'habilitadoriscosacado_pes' => false,
        ], fn ($valor) => $valor !== null);

        $local = self::telefoneLocal($pessoa);

        return array_filter([
            'nao_validar_campos_obrigatorios' => self::SEM_VALIDACAO_DO_UAU,
            'info_pes' => $info,
            'info_pesfis' => $fisica ? ['cod_pf' => 0] : null,
            'infopes_jur' => $fisica ? null : ['cod_pj' => 0],
            'info_pesendereco_principal' => self::enderecoPrincipal($pessoa, 0, null),
            'dspes_tel_json' => $local === null ? null : self::jsonTelefones([$local]),
        ], fn ($valor) => $valor !== null);
    }

    /** @return array<string, mixed> */
    private static function alteracao(PessoaFisica|PessoaJuridica $pessoa, CadastroUau $atual, string $usuario, ?array $retrato): array
    {
        $fisica = $pessoa->tipoUau() === TipoPessoaUau::Fisica;

        // D7e.3: o que o sistema mantém vai por cima; texto vazio limpa o campo no UAU.
        $proprios = [
            'nome_pes' => self::texto($pessoa->nomeUau()) ?? ($atual->pessoa['nome_pes'] ?? ''),
            'cpf_pes' => $pessoa->documentoUau(),
            'email_pes' => self::texto($pessoa->email) ?? '',
            'atinat_pes' => $pessoa->ativo ? 0 : 1,
        ];

        if ($fisica && $pessoa->nascimento !== null) {
            $proprios['dtnasc_pes'] = $pessoa->nascimento->format('Y-m-d\T00:00:00');
        }

        if (! $fisica) {
            $proprios += [
                'nomefant_pes' => self::texto($pessoa->nome_fantasia) ?? '',
                'inscrmunic_pes' => self::texto($pessoa->inscricao_municipal) ?? '',
                'inscrest_pes' => self::texto($pessoa->inscricao_estadual) ?? '',
            ];
        }

        // D7e.6: status, interno/externo, autor e datas do cadastro seguem o UAU.
        $info = ['cod_pes' => $atual->codigo] + $proprios + $atual->pessoa;
        $info['usralt_pes'] = $usuario;
        $info['dataalt_pes'] = self::agora();

        // D7e.5: sem info_pesfis/infopes_jur, o UAU mantém os dados da PF e da PJ.
        return array_filter([
            'nao_validar_campos_obrigatorios' => self::SEM_VALIDACAO_DO_UAU,
            'info_pes' => $info,
            'info_pesendereco_principal' => self::enderecoPrincipal($pessoa, $atual->codigo, $atual->enderecos[CadastroUau::ENDERECO_PRINCIPAL] ?? null),
            'infopesendereco_cobranca' => $atual->enderecos[CadastroUau::ENDERECO_COBRANCA] ?? null,
            'infopesendereco_comercial' => $atual->enderecos[CadastroUau::ENDERECO_COMERCIAL] ?? null,
            'dspes_tel_json' => self::jsonTelefones(self::telefonesDaAlteracao($pessoa, $atual, $retrato)),
        ], fn ($valor) => $valor !== null);
    }

    /**
     * D7e.8: o endereço do sistema por cima do principal do UAU. Os códigos de
     * cidade, bairro e logradouro só ficam se esses três não mudaram.
     *
     * @param  array<string, mixed>|null  $doUau
     * @return array<string, mixed>|null
     */
    private static function enderecoPrincipal(PessoaFisica|PessoaJuridica $pessoa, int $codigo, ?array $doUau): ?array
    {
        $endereco = $pessoa->endereco;

        if ($endereco === null || $endereco->vazio()) {
            return $doUau;
        }

        $local = [
            'Endereco_pend' => self::texto($endereco->logradouro) ?? '',
            'NumEnd_pend' => self::texto($endereco->numero) ?? '',
            'ComplEndereco_pend' => self::texto($endereco->complemento) ?? '',
            'Bairro_pend' => self::texto($endereco->bairro) ?? '',
            'Cidade_pend' => self::texto($endereco->cidade) ?? '',
            'UF_pend' => self::texto($endereco->uf) ?? '',
            'CEP_pend' => self::texto($endereco->cep) ?? '',
        ];

        $base = $doUau ?? [];
        $mesmoLugar = $doUau !== null && collect(['Endereco_pend', 'Bairro_pend', 'Cidade_pend'])
            ->every(fn ($campo) => self::igual($doUau[$campo] ?? null, $local[$campo]));

        if (! $mesmoLugar) {
            unset($base['NumCid_pend'], $base['NumBrr_pend'], $base['NumLogr_pend']);
        }

        $resultado = ['CodPes_pend' => $codigo, 'Tipo_pend' => CadastroUau::ENDERECO_PRINCIPAL] + $local + $base;

        // Na inclusão, a E2-6 não mandava campo vazio: segue assim.
        return $doUau === null ? array_filter($resultado, fn ($valor) => $valor !== '') : $resultado;
    }

    /**
     * D7e.7: o UAU substitui a lista toda. Vão os telefones do UAU, menos o que
     * o sistema tinha enviado antes, e o do sistema como principal.
     *
     * @return list<array<string, mixed>>
     */
    private static function telefonesDaAlteracao(PessoaFisica|PessoaJuridica $pessoa, CadastroUau $atual, ?array $retrato): array
    {
        $local = self::telefoneLocal($pessoa);
        $anterior = self::digitosTelefone($retrato['telefone'] ?? null);
        $digitosLocal = $local === null ? null : $local['ddd_tel'].$local['fone_tel'];

        $mantidos = [];
        foreach ($atual->telefones as $telefone) {
            $digitos = self::digitosTelefone($telefone['ddd_tel'].$telefone['fone_tel']);

            if ($digitos === $digitosLocal || ($anterior !== null && $digitos === $anterior)) {
                continue;
            }

            $mantidos[] = [
                'ddd_tel' => $telefone['ddd_tel'],
                'fone_tel' => $telefone['fone_tel'],
                'ram_tel' => $telefone['ram_tel'],
                'tipo_tel' => $telefone['tipo_tel'],
                'TipoTel_tel' => '',
                'ExisteTel_tel' => false,
                'Principal_tel' => $local === null ? $telefone['Principal_tel'] : 0,
            ];
        }

        return $local === null ? $mantidos : [$local, ...$mantidos];
    }

    /** O telefone do cadastro local como principal, ou null sem DDD + número. */
    private static function telefoneLocal(PessoaFisica|PessoaJuridica $pessoa): ?array
    {
        $digitos = self::digitosTelefone($pessoa->telefone);

        if ($digitos === null || strlen($digitos) < 10) {
            return null;
        }

        $numero = substr($digitos, 2);

        return [
            'ddd_tel' => substr($digitos, 0, 2),
            'fone_tel' => $numero,
            'ram_tel' => '',
            'tipo_tel' => match (true) {
                strlen($numero) === 9 => self::TEL_CELULAR,
                $pessoa->tipoUau() === TipoPessoaUau::Fisica => self::TEL_RESIDENCIAL,
                default => self::TEL_COMERCIAL,
            },
            'TipoTel_tel' => '',
            'ExisteTel_tel' => false,
            'Principal_tel' => 1,
        ];
    }

    /** Só os dígitos, sem o DDI 55 quando sobra mais que DDD + número. */
    private static function digitosTelefone(?string $telefone): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $telefone);

        if (strlen($digitos) > 11 && str_starts_with($digitos, '55')) {
            $digitos = substr($digitos, 2);
        }

        return $digitos === '' ? null : $digitos;
    }

    /** O formato antigo: [{"PesTel": [estrutura, telefone...]}], como texto JSON. A lista vazia limpa os telefones. */
    private static function jsonTelefones(array $telefones): string
    {
        return json_encode([['PesTel' => [self::ESTRUTURA_TELEFONE, ...$telefones]]], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function igual(mixed $a, mixed $b): bool
    {
        $normalizar = fn ($v) => mb_strtoupper(preg_replace('/\s+/', ' ', trim((string) $v)));

        return $normalizar($a) === $normalizar($b);
    }

    private static function agora(): string
    {
        return CarbonImmutable::now()->format('Y-m-d\TH:i:s');
    }

    private static function texto(?string $valor): ?string
    {
        $valor = trim((string) $valor);

        return $valor === '' ? null : $valor;
    }
}
