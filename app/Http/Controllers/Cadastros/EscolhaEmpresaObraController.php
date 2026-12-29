<?php

namespace App\Http\Controllers\Cadastros;

use App\Actions\Cadastros\CatalogoUau;
use App\Actions\Cadastros\DefinirEmpresaEmUso;
use App\Actions\Cadastros\DefinirObrasEmUso;
use App\Http\Controllers\Controller;
use App\Integrations\Uau\Data\EmpresaUau;
use App\Integrations\Uau\Data\ObraUau;
use App\Models\Empresa;
use App\Models\Obra;
use App\Support\Documento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Escolha das empresas e obras do UAU usadas no sistema (E1 fatia 7h).
 *
 * A lista vem do UAU por um job (a tela não chama o UAU). O que está em uso e
 * saiu da lista do UAU continua aparecendo, para poder ser retirado.
 */
class EscolhaEmpresaObraController extends Controller
{
    public function index()
    {
        return view('cadastros.empresas.escolher');
    }

    public function lista(): JsonResponse
    {
        $estado = CatalogoUau::estado();

        return response()->json([
            'situacao' => $estado['situacao'],
            'mensagem' => $estado['mensagem'],
            'carregado_em' => $estado['carregado_em']?->setTimezone(config('app.timezone'))->format('d/m/Y H:i'),
            'empresas' => $this->empresas(),
        ]);
    }

    public function atualizar(): JsonResponse
    {
        CatalogoUau::atualizar();

        return response()->json(['success' => true]);
    }

    public function empresa(Request $request, DefinirEmpresaEmUso $definir, int $codigo): JsonResponse
    {
        $emUso = $request->validate(['em_uso' => ['required', 'boolean']])['em_uso'];

        $empresa = $definir->executar($codigo, (bool) $emUso);

        return response()->json([
            'success' => true,
            'message' => $emUso ? "{$empresa->razao_social} em uso. Agora escolha as obras." : "{$empresa->razao_social} saiu de uso.",
        ]);
    }

    public function obras(int $codigo): JsonResponse
    {
        $empresa = Empresa::where('uau_codigo', $codigo)->emUso()->firstOrFail();
        $emUso = $empresa->obras()->emUso()->get()->toBase()->keyBy('uau_codigo');

        $doUau = collect(CatalogoUau::obras($codigo) ?? [])->map(fn (ObraUau $o) => [
            'codigo' => $o->codigo,
            'descricao' => $o->descricao,
            'status' => (new Obra(['status_uau' => $o->status]))->statusRotulo(),
            'em_uso' => $emUso->has($o->codigo),
            'na_lista' => true,
        ]);
        $foraDaLista = $emUso->except($doUau->pluck('codigo')->all())->map(fn (Obra $o) => [
            'codigo' => $o->uau_codigo,
            'descricao' => $o->descricao,
            'status' => $o->statusRotulo(),
            'em_uso' => true,
            'na_lista' => false,
        ]);

        return response()->json(['obras' => $doUau->concat($foraDaLista)->sortBy(fn ($o) => mb_strtolower($o['descricao']))->values()]);
    }

    public function definirObras(Request $request, DefinirObrasEmUso $definir, int $codigo): JsonResponse
    {
        $validos = $request->validate([
            'codigos' => ['required', 'array', 'max:5000'],
            'codigos.*' => ['required', 'string', 'max:20'],
            'em_uso' => ['required', 'boolean'],
        ], [], ['codigos' => 'obras']);

        $mantidas = $definir->executar($codigo, array_values($validos['codigos']), (bool) $validos['em_uso']);

        return response()->json([
            'success' => $mantidas === [],
            'message' => $mantidas === []
                ? 'Obras atualizadas.'
                : 'Continuam em uso, porque há colaborador nelas: '.implode(', ', $mantidas).'. Troque o centro de custo antes.',
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function empresas(): array
    {
        $emUso = Empresa::emUso()->withCount(['obras as obras_em_uso' => fn ($q) => $q->emUso()])->get()->toBase()->keyBy('uau_codigo');
        $totais = CatalogoUau::totalDeObras() ?? [];

        $doUau = collect(CatalogoUau::empresas() ?? [])->map(fn (EmpresaUau $e) => [
            'codigo' => $e->codigo,
            'razao_social' => $e->razaoSocial,
            'cnpj' => $e->cnpj,
            'cnpj_formatado' => Documento::formatar($e->cnpj),
            'em_uso' => $emUso->has($e->codigo),
            'na_lista' => true,
            'obras' => $totais[$e->codigo] ?? 0,
            'obras_em_uso' => $emUso->get($e->codigo)?->obras_em_uso ?? 0,
        ]);
        $foraDaLista = $emUso->except($doUau->pluck('codigo')->all())->map(fn (Empresa $e) => [
            'codigo' => $e->uau_codigo,
            'razao_social' => $e->razao_social,
            'cnpj' => $e->cnpj,
            'cnpj_formatado' => $e->cnpj_formatado,
            'em_uso' => true,
            'na_lista' => false,
            'obras' => $e->obras_em_uso,
            'obras_em_uso' => $e->obras_em_uso,
        ]);

        return $doUau->concat($foraDaLista)->sortBy(fn ($e) => mb_strtolower($e['razao_social']))->values()->all();
    }
}
