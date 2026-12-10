<?php

namespace App\Actions\Cadastros;

use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Andamento da busca de uma pessoa no UAU no início do cadastro (E2 fatia 4a, D4a.1).
 *
 * A tela inicia a busca, o BuscarPessoaUauJob grava o resultado e a tela lê
 * o andamento pela chave. Fica no cache por 15 minutos.
 */
class BuscaPessoaUau
{
    public const CONSULTANDO = 'consultando';
    public const ENCONTRADA = 'encontrada';
    public const NAO_ENCONTRADA = 'nao_encontrada';
    public const FALHA = 'falha';

    private const MINUTOS = 15;

    /** Pessoa local com o documento (11 dígitos: PF; 14: PJ), inclusive excluída. */
    public static function local(string $documento): PessoaFisica|PessoaJuridica|null
    {
        return match (strlen($documento)) {
            11 => PessoaFisica::withTrashed()->where('cpf', $documento)->first(),
            14 => PessoaJuridica::withTrashed()->where('cnpj', $documento)->first(),
            default => null,
        };
    }

    /** Registra uma busca nova e devolve a chave. */
    public static function iniciar(int $usuarioId, string $tipo, string $documento): string
    {
        $chave = (string) Str::uuid();

        self::gravar($chave, [
            'usuario' => $usuarioId,
            'tipo' => $tipo,
            'documento' => $documento,
            'situacao' => self::CONSULTANDO,
        ]);

        return $chave;
    }

    /** @return array{usuario: int, tipo: string, documento: string, situacao: string, pessoa?: int, inativa?: bool, mensagem?: string}|null */
    public static function ler(string $chave): ?array
    {
        return Cache::get(self::cacheKey($chave));
    }

    /** @param  array<string, mixed>  $dados  Situação final e o que a tela precisa dela. */
    public static function concluir(string $chave, array $dados): void
    {
        $atual = self::ler($chave);

        if ($atual === null) {
            return;
        }

        self::gravar($chave, array_merge($atual, $dados));
    }

    /** @param  array<string, mixed>  $dados */
    private static function gravar(string $chave, array $dados): void
    {
        Cache::put(self::cacheKey($chave), $dados, now()->addMinutes(self::MINUTOS));
    }

    private static function cacheKey(string $chave): string
    {
        return "busca-uau:{$chave}";
    }
}
