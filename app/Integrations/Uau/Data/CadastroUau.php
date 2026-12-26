<?php

namespace App\Integrations\Uau\Data;

/**
 * O cadastro de uma pessoa no UAU com os nomes de campo de Pessoas/GravarPessoa
 * (E1 fatia 7e, D7e.2): a base do corpo de uma alteração, para o envio trocar só
 * os campos do sistema e devolver o resto como o UAU tem.
 *
 * Vem de ConsultarPessoaPorChave, ConsultarEnderecoPessoasPorChave (tipos 0, 1
 * e 2) e ConsultarTelefonePesPorChave. A senha do UAU Web nunca fica aqui.
 */
final class CadastroUau
{
    /** Tipo_pend: 0 principal, 1 cobrança, 2 comercial. */
    public const ENDERECO_PRINCIPAL = 0;

    public const ENDERECO_COBRANCA = 1;

    public const ENDERECO_COMERCIAL = 2;

    /** Campos de info_pes no Swagger, em minúsculas; os outros da consulta não vão na gravação. */
    private const CAMPOS_PESSOA = [
        'cod_pes', 'nome_pes', 'tipo_pes', 'cpf_pes', 'dtcad_pes', 'dtnasc_pes', 'intext_pes', 'usrcad_pes',
        'usralt_pes', 'status_pes', 'tratamento_pes', 'siglaobr_pes', 'email_pes', 'endwww_pes', 'matricula_pes',
        'atinat_pes', 'dataalt_pes', 'nomefant_pes', 'anexos_pes', 'inscrmunic_pes', 'inscrest_pes', 'siglaemp_pes',
        'cnae_pes', 'datacadportal_pes', 'cadastradoprefeituragyn_pes', 'habilitadoriscosacado_pes', 'cei_pes',
    ];

    /** Campos de endereço do Swagger, com a grafia que a gravação usa. */
    public const CAMPOS_ENDERECO = [
        'CodPes_pend', 'Tipo_pend', 'Endereco_pend', 'Bairro_pend', 'Cidade_pend', 'UF_pend', 'CEP_pend', 'NumEnd_pend',
        'ComplEndereco_pend', 'ReferEnd_pend', 'Proprio_pend', 'NumCid_pend', 'NumBrr_pend', 'NumLogr_pend',
        'CodEmp_pend', 'NomeEmp_pend', 'TipoEndEmp_pend',
    ];

    /**
     * @param  array<string, mixed>  $pessoa  info_pes, chaves em minúsculas, sem nulos, sem login nem senha.
     * @param  array<int, array<string, mixed>>  $enderecos  Por Tipo_pend; só os que têm logradouro.
     * @param  list<array{ddd_tel: string, fone_tel: string, ram_tel: string, tipo_tel: int|null, Principal_tel: int}>  $telefones
     * @param  bool  $temAcessoUauWeb  O cadastro tem login do UAU Web (D7e.9).
     */
    public function __construct(
        public readonly int $codigo,
        public readonly array $pessoa,
        public readonly array $enderecos,
        public readonly array $telefones,
        public readonly bool $temAcessoUauWeb,
    ) {
    }

    /**
     * Monta a partir das linhas das consultas (já sem a linha de estrutura).
     *
     * @param  array<string, mixed>  $pessoa
     * @param  list<array<string, mixed>>  $enderecos
     * @param  list<array<string, mixed>>  $telefones
     */
    public static function deLinhas(int $codigo, array $pessoa, array $enderecos, array $telefones): self
    {
        $pessoa = array_change_key_case(array_map(self::valor(...), $pessoa));
        $login = trim((string) ($pessoa['login_pes'] ?? ''));

        $porTipo = [];
        foreach ($enderecos as $linha) {
            $endereco = self::endereco($linha);

            if ($endereco !== null) {
                $porTipo[(int) $endereco['Tipo_pend']] = $endereco;
            }
        }

        return new self(
            codigo: $codigo,
            pessoa: array_filter(
                array_intersect_key($pessoa, array_flip(self::CAMPOS_PESSOA)),
                fn ($valor) => $valor !== null,
            ),
            enderecos: $porTipo,
            telefones: array_values(array_filter(array_map(self::telefone(...), $telefones))),
            temAcessoUauWeb: $login !== '',
        );
    }

    /** @return array<string, mixed>|null */
    private static function endereco(array $linha): ?array
    {
        $minusculas = array_change_key_case(array_map(self::valor(...), $linha));
        $endereco = [];

        foreach (self::CAMPOS_ENDERECO as $campo) {
            $valor = $minusculas[strtolower($campo)] ?? null;

            if ($valor !== null) {
                $endereco[$campo] = $valor;
            }
        }

        if (! isset($endereco['Tipo_pend']) || trim((string) ($endereco['Endereco_pend'] ?? '')) === '') {
            return null;
        }

        return $endereco;
    }

    /** @return array{ddd_tel: string, fone_tel: string, ram_tel: string, tipo_tel: int|null, Principal_tel: int}|null */
    private static function telefone(array $linha): ?array
    {
        $linha = array_change_key_case(array_map(self::valor(...), $linha));
        $fone = trim((string) ($linha['fone_tel'] ?? ''));

        if ($fone === '') {
            return null;
        }

        return [
            'ddd_tel' => trim((string) ($linha['ddd_tel'] ?? '')),
            'fone_tel' => $fone,
            'ram_tel' => trim((string) ($linha['ram_tel'] ?? '')),
            'tipo_tel' => isset($linha['tipo_tel']) ? (int) $linha['tipo_tel'] : null,
            'Principal_tel' => (int) ($linha['principal_tel'] ?? 0),
        ];
    }

    /** As consultas do UAU devolvem o texto "null" no lugar de nulo. */
    private static function valor(mixed $valor): mixed
    {
        return $valor === 'null' ? null : $valor;
    }
}
