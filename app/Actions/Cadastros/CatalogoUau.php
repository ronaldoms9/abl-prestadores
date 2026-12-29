<?php

namespace App\Actions\Cadastros;

use App\Integrations\Uau\Data\EmpresaUau;
use App\Integrations\Uau\Data\ObraUau;
use App\Integrations\Uau\Jobs\CarregarCatalogoUauJob;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Lista de empresas e obras ativas do UAU para a tela de escolha (E1 fatia 7h, D7h.2).
 *
 * A tela pede a carga, o CarregarCatalogoUauJob consulta o UAU e guarda a lista
 * no cache por 60 minutos. O andamento fica à parte: uma atualização que falha
 * não apaga a lista anterior.
 */
class CatalogoUau
{
    public const VAZIO = 'vazio';
    public const CONSULTANDO = 'consultando';
    public const PRONTO = 'pronto';
    public const FALHA = 'falha';

    private const MINUTOS = 60;

    /** Acima do timeout do job: depois disso, a carga é dada como perdida. */
    private const ESPERA_SEGUNDOS = 240;

    private const LISTA = 'catalogo-uau:lista';
    private const ANDAMENTO = 'catalogo-uau:andamento';

    /** Pede a lista ao UAU, se já não houver uma carga em andamento. */
    public static function atualizar(): void
    {
        if (self::estado()['situacao'] === self::FALHA) {
            Cache::forget(self::ANDAMENTO);
        }

        // add() só grava se não houver andamento: dois cliques não fazem duas consultas.
        if (Cache::add(self::ANDAMENTO, ['situacao' => self::CONSULTANDO], self::ESPERA_SEGUNDOS)) {
            CarregarCatalogoUauJob::dispatch();
        }
    }

    /**
     * @param  list<EmpresaUau>  $empresas
     * @param  list<ObraUau>  $obras
     */
    public static function guardar(array $empresas, array $obras): void
    {
        // Arrays simples: o cache não depende das classes do cliente do UAU.
        Cache::put(self::LISTA, [
            'carregado_em' => now()->toIso8601String(),
            'empresas' => collect($empresas)->mapWithKeys(fn (EmpresaUau $e) => [$e->codigo => get_object_vars($e)])->all(),
            'obras' => collect($obras)->groupBy('empresaCodigo')->map(fn ($grupo) => $grupo
                ->map(fn (ObraUau $o) => [
                    'dataInicio' => $o->dataInicio?->toDateString(),
                    'dataFim' => $o->dataFim?->toDateString(),
                    'alteradaEm' => null,
                ] + get_object_vars($o))->values()->all())->all(),
        ], now()->addMinutes(self::MINUTOS));
        Cache::forget(self::ANDAMENTO);
    }

    public static function falhar(string $mensagem): void
    {
        Cache::put(self::ANDAMENTO, ['situacao' => self::FALHA, 'mensagem' => $mensagem], now()->addMinutes(self::MINUTOS));
    }

    /** @return array{situacao: string, mensagem: string|null, carregado_em: CarbonImmutable|null} */
    public static function estado(): array
    {
        $andamento = Cache::get(self::ANDAMENTO);
        $lista = Cache::get(self::LISTA);

        return [
            'situacao' => $andamento['situacao'] ?? ($lista === null ? self::VAZIO : self::PRONTO),
            'mensagem' => $andamento['mensagem'] ?? null,
            'carregado_em' => $lista === null ? null : CarbonImmutable::parse($lista['carregado_em']),
        ];
    }

    /** @return array<int, EmpresaUau>|null Por código; null sem lista carregada. */
    public static function empresas(): ?array
    {
        $lista = Cache::get(self::LISTA);

        return $lista === null ? null : array_map(fn (array $e) => new EmpresaUau(...$e), $lista['empresas']);
    }

    /** @return array<int, int>|null Quantidade de obras ativas por código de empresa. */
    public static function totalDeObras(): ?array
    {
        $lista = Cache::get(self::LISTA);

        return $lista === null ? null : array_map(count(...), $lista['obras']);
    }

    /** @return list<ObraUau>|null Obras ativas da empresa; null sem lista carregada. */
    public static function obras(int $empresaCodigo): ?array
    {
        $lista = Cache::get(self::LISTA);

        return $lista === null ? null : array_map(fn (array $o) => new ObraUau(...[
            'dataInicio' => $o['dataInicio'] === null ? null : CarbonImmutable::parse($o['dataInicio']),
            'dataFim' => $o['dataFim'] === null ? null : CarbonImmutable::parse($o['dataFim']),
        ] + $o), $lista['obras'][$empresaCodigo] ?? []);
    }
}
