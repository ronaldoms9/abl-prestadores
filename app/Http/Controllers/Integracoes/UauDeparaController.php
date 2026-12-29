<?php

namespace App\Http\Controllers\Integracoes;

use App\Http\Controllers\Controller;
use App\Integrations\Uau\Mappers\TituloPagarPayload;
use App\Models\Obra;
use App\Models\UauMapeamento;
use App\Support\Auditoria;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** De-para dos códigos do UAU usados no título a pagar (E5 fatia 6, D6.7). */
class UauDeparaController extends Controller
{
    public function index()
    {
        $obras = Obra::query()->with('empresa')->orderBy('descricao')->get();

        return view('integracoes.depara', [
            'linhas' => UauMapeamento::query()->whereIn('tipo', array_keys(TituloPagarPayload::TIPOS))->orderBy('tipo')->orderBy('chave_local')->get(),
            // Só as em uso para incluir; os nomes valem para as linhas já gravadas.
            'obras' => $obras->filter(fn (Obra $o) => $o->em_uso && $o->ativo),
            'nomesObras' => $obras->mapWithKeys(fn (Obra $o) => [(string) $o->id => $o->uau_codigo.' · '.$o->descricao]),
            'tipos' => TituloPagarPayload::TIPOS,
        ]);
    }

    public function store(Request $request)
    {
        $validos = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(TituloPagarPayload::TIPOS))],
            'chave_local' => ['required', 'string', function ($atributo, $valor, $falha) {
                if ($valor !== '*' && ! Obra::query()->emUso()->whereKey($valor)->exists()) {
                    $falha('Escolha uma obra ou "Todas as obras".');
                }
            }],
            'codigo_uau' => ['required', 'string', 'max:50'],
        ], [], ['tipo' => 'tipo', 'chave_local' => 'obra', 'codigo_uau' => 'código no UAU']);

        if (UauMapeamento::query()->where('tipo', $validos['tipo'])->where('chave_local', $validos['chave_local'])->exists()) {
            return back()->withInput()->with('error', 'Já existe um código para este tipo e esta obra. Exclua o atual antes de incluir outro.');
        }

        $linha = UauMapeamento::create(['tipo' => $validos['tipo'], 'chave_local' => $validos['chave_local'], 'codigo_uau' => trim($validos['codigo_uau'])]);
        Auditoria::registrar('uau-depara-incluido', $linha, $linha->only(['tipo', 'chave_local', 'codigo_uau']));

        return redirect()->route('uau-depara.index')->with('success', 'De-para incluído.');
    }

    public function destroy($id)
    {
        $linha = UauMapeamento::query()->whereIn('tipo', array_keys(TituloPagarPayload::TIPOS))->findOrFail($id);
        Auditoria::registrar('uau-depara-excluido', $linha, $linha->only(['tipo', 'chave_local', 'codigo_uau']));
        // Exclusão definitiva: a unicidade (tipo, chave_local) não deixaria incluir de novo.
        $linha->forceDelete();

        return redirect()->route('uau-depara.index')->with('success', 'De-para excluído.');
    }
}
