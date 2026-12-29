<?php

namespace App\Support;

/**
 * Lista oficial de bancos brasileiros (código COMPE/FEBRABAN → nome) para
 * tradução na importação do UAU e seleção nos formulários de PF e PJ.
 */
final class Bancos
{
    /** @var array<string, string> Código com 3 dígitos => nome curto. */
    public const LISTA = [
        '001' => 'Banco do Brasil',
        '003' => 'Banco da Amazônia',
        '004' => 'Banco do Nordeste',
        '007' => 'BNDES',
        '012' => 'Banco Inbursa',
        '021' => 'Banestes',
        '025' => 'Banco Alfa',
        '033' => 'Santander',
        '037' => 'Banpará',
        '041' => 'Banrisul',
        '047' => 'Banese',
        '065' => 'Banco AndBank',
        '069' => 'Banco Crefisa',
        '070' => 'BRB - Banco de Brasília',
        '074' => 'Banco J. Safra',
        '077' => 'Banco Inter',
        '082' => 'Banco Topázio',
        '084' => 'Uniprime',
        '085' => 'Ailos / Viacredi',
        '097' => 'Credisis',
        '102' => 'XP Investimentos',
        '104' => 'Caixa Econômica Federal',
        '121' => 'Agibank',
        '125' => 'Banco Genial',
        '133' => 'Cresol',
        '136' => 'Unicred',
        '184' => 'Itaú BBA',
        '197' => 'Stone Pagamentos',
        '208' => 'BTG Pactual',
        '212' => 'Banco Original',
        '218' => 'Banco BS2',
        '224' => 'Banco Fibra',
        '237' => 'Bradesco',
        '246' => 'Banco ABC Brasil',
        '260' => 'Nubank',
        '274' => 'BMP Money Plus',
        '280' => 'Will Bank',
        '290' => 'PagBank / PagSeguro',
        '301' => 'BPP Instituição de Pagamento',
        '318' => 'Banco BMG',
        '323' => 'Mercado Pago',
        '329' => 'QI Sociedade de Crédito Direto',
        '332' => 'Acesso / Méliuz',
        '336' => 'C6 Bank',
        '341' => 'Itaú Unibanco',
        '364' => 'Efí / Gerencianet',
        '368' => 'Banco CSF (Carrefour)',
        '380' => 'PicPay',
        '389' => 'Banco Mercantil do Brasil',
        '403' => 'Cora',
        '422' => 'Banco Safra',
        '461' => 'Asaas',
        '536' => 'Neon Pagamentos',
        '604' => 'Banco Industrial do Brasil',
        '623' => 'Banco Pan',
        '633' => 'Banco Rendimento',
        '637' => 'Banco Sofisa',
        '643' => 'Banco Pine',
        '654' => 'Banco Digimais',
        '655' => 'Banco Votorantim (BV)',
        '707' => 'Banco Daycoval',
        '739' => 'Banco Cetelem',
        '741' => 'Banco Ribeirão Preto',
        '743' => 'Banco Semear',
        '745' => 'Citibank',
        '746' => 'Banco Modal',
        '748' => 'Sicredi',
        '756' => 'Sicoob',
    ];

    /**
     * Opções para o <select>: código 3 dígitos => "CCC - Nome".
     *
     * @return array<string, string>
     */
    public static function opcoes(): array
    {
        $opcoes = [];
        foreach (self::LISTA as $codigo => $nome) {
            $opcoes[$codigo] = "{$codigo} - {$nome}";
        }

        return $opcoes;
    }

    /**
     * Formata um código numérico (ex.: 1, "104") ou texto ("001 - BB") no padrão
     * "CCC - Nome" quando conhecido, ou "CCC" quando só há código fora da lista.
     */
    public static function formatar(int|string $valor): string
    {
        $codigo = is_int($valor) ? $valor : self::codigo($valor);

        if ($codigo === null) {
            return trim((string) $valor);
        }

        $chave = str_pad((string) $codigo, 3, '0', STR_PAD_LEFT);

        return isset(self::LISTA[$chave]) ? "{$chave} - ".self::LISTA[$chave] : $chave;
    }

    /**
     * Extrai o código numérico inteiro do banco (ex.: "001 - Banco do Brasil" → 1).
     * Devolve null quando não começa por dígitos.
     */
    public static function codigo(?string $banco): ?int
    {
        if ($banco === null) {
            return null;
        }

        if (preg_match('/^\s*(\d{1,4})\b/', $banco, $m) !== 1) {
            return null;
        }

        $numero = (int) $m[1];

        return $numero > 0 ? $numero : null;
    }
}
