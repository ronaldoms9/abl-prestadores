<?php

namespace App\Integrations\Uau\Mappers;

use App\Integrations\Uau\Data\PessoaUau;
use App\Integrations\Uau\Data\TipoPessoaUau;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Support\Endereco;

/**
 * Os campos que o sistema e o UAU compartilham, normalizados para comparar
 * (E2 fatia 4, D4.6). O mesmo formato serve para a pessoa local, para a do UAU
 * e para o retrato guardado em uau_retrato.
 *
 * Texto é comparado sem diferenciar maiúsculas e espaços repetidos: o UAU pode
 * devolver o nome em caixa alta, e isso não é uma mudança.
 */
final class RetratoPessoa
{
    public const CAMPOS_PF = ['nome', 'nascimento', 'email', 'telefone', 'endereco', 'ativo'];

    public const CAMPOS_PJ = ['razao_social', 'nome_fantasia', 'inscricao_municipal', 'inscricao_estadual', 'email', 'telefone', 'endereco', 'ativo'];

    public const ROTULOS = [
        'nome' => 'Nome',
        'razao_social' => 'Razão social',
        'nome_fantasia' => 'Nome fantasia',
        'inscricao_municipal' => 'Inscrição municipal',
        'inscricao_estadual' => 'Inscrição estadual',
        'nascimento' => 'Nascimento',
        'email' => 'E-mail',
        'telefone' => 'Telefone',
        'endereco' => 'Endereço',
        'ativo' => 'Situação',
    ];

    /** @return array<string, mixed> */
    public static function deModel(PessoaFisica|PessoaJuridica $pessoa): array
    {
        $campos = self::campos($pessoa->tipoUau());
        $dados = [];

        foreach ($campos as $campo) {
            $dados[$campo] = match ($campo) {
                'nascimento' => $pessoa->nascimento?->toDateString(),
                'endereco' => $pessoa->endereco?->toArray(),
                default => $pessoa->{$campo},
            };
        }

        return self::normalizar($dados);
    }

    /** @return array<string, mixed> */
    public static function deUau(PessoaUau $pessoa): array
    {
        $dados = $pessoa->tipo === TipoPessoaUau::Fisica ? PessoaMapper::fisica($pessoa) : PessoaMapper::juridica($pessoa);
        $dados['endereco'] = $dados['endereco']?->toArray();

        return self::normalizar(array_intersect_key($dados, array_flip(self::campos($pessoa->tipo))));
    }

    /**
     * Campos com valor diferente entre dois retratos.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     * @return list<string>
     */
    public static function diferencas(array $a, array $b): array
    {
        $campos = array_unique([...array_keys($a), ...array_keys($b)]);

        return array_values(array_filter($campos, fn ($campo) => self::comparavel($a[$campo] ?? null) !== self::comparavel($b[$campo] ?? null)));
    }

    /**
     * Atributos do model a partir de um retrato ("usar o do UAU").
     *
     * @param  array<string, mixed>  $retrato
     * @return array<string, mixed>
     */
    public static function atributos(array $retrato): array
    {
        $atributos = $retrato;

        if (array_key_exists('endereco', $atributos)) {
            $atributos['endereco'] = $atributos['endereco'] === null ? null : Endereco::fromArray($atributos['endereco']);
        }

        return $atributos;
    }

    /** Texto para a tabela do conflito. */
    public static function exibir(string $campo, mixed $valor): string
    {
        return match (true) {
            $valor === null || $valor === '' => '—',
            $campo === 'ativo' => $valor ? 'Ativa' : 'Inativa',
            $campo === 'nascimento' => \Carbon\CarbonImmutable::parse($valor)->format('d/m/Y'),
            $campo === 'endereco' => Endereco::fromArray($valor)->formatado() ?: '—',
            default => (string) $valor,
        };
    }

    /** @return list<string> */
    public static function campos(TipoPessoaUau $tipo): array
    {
        return $tipo === TipoPessoaUau::Fisica ? self::CAMPOS_PF : self::CAMPOS_PJ;
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private static function normalizar(array $dados): array
    {
        foreach ($dados as $campo => $valor) {
            $dados[$campo] = match ($campo) {
                'ativo' => (bool) $valor,
                'telefone' => ($digitos = preg_replace('/\D/', '', (string) $valor)) === '' ? null : $digitos,
                'endereco' => self::endereco($valor),
                default => self::texto($valor),
            };
        }

        return $dados;
    }

    private static function endereco(mixed $valor): ?array
    {
        if (! is_array($valor)) {
            return null;
        }

        $endereco = Endereco::fromArray($valor);

        return $endereco->vazio() ? null : $endereco->toArray();
    }

    private static function texto(mixed $valor): ?string
    {
        $texto = trim(preg_replace('/\s+/u', ' ', (string) $valor));

        return $texto === '' ? null : $texto;
    }

    private static function comparavel(mixed $valor): string
    {
        if (is_array($valor)) {
            // O MySQL guarda o JSON com as chaves em outra ordem: a ordem não pode contar (E1 fatia 7e).
            if (! array_is_list($valor)) {
                ksort($valor);
            }

            $valor = implode('|', array_map(fn ($v) => self::comparavel($v), $valor));
        }

        return mb_strtolower(json_encode($valor, JSON_UNESCAPED_UNICODE));
    }
}
