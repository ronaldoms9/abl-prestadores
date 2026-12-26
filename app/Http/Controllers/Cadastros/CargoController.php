<?php

namespace App\Http\Controllers\Cadastros;

use App\Http\Controllers\Controller;
use App\Models\Cargo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Yajra\DataTables\DataTables;
use Yajra\DataTables\Html\Builder;

/**
 * Cadastro de cargos (E1 fatia 7d). A faixa é só informativa até a remuneração
 * chegar na E2. Cargo com colaboradores não é excluído: é desativado.
 */
class CargoController extends Controller
{
    use FiltraCadastro, ValidaFormulario;

    public function index(Request $request, Builder $builder)
    {
        if ($request->ajax()) {
            return $this->dados($request);
        }

        $html = $builder->columns([
            ['data' => 'nome', 'name' => 'nome', 'title' => 'Cargo'],
            ['data' => 'faixa', 'name' => 'faixa_min', 'title' => 'Faixa de remuneração', 'class' => 'text-nowrap', 'orderable' => false],
            ['data' => 'colaboradores', 'name' => 'colaboradores', 'title' => 'Colaboradores', 'orderable' => false, 'searchable' => false, 'class' => 'text-end'],
            ['data' => 'situacao', 'name' => 'ativo', 'title' => 'Situação'],
            ['data' => 'action', 'name' => 'action', 'title' => '', 'orderable' => false, 'class' => 'td-actions'],
        ])->ajaxWithForm(route('cargo.index'), '#filtros-cadastro')->parameters($this->parametrosTabela([[0, 'asc']]));

        return $this->telaDeConsulta([
            'titulo' => 'Cargos',
            'placeholder' => 'Nome do cargo',
            'aviso' => 'A faixa de remuneração é só informativa: a remuneração do colaborador chega na Entrega 2.',
            'html' => $html,
            'novo' => auth()->user()->can('cargo-create') ? ['rota' => route('cargo.form'), 'rotulo' => 'Novo cargo'] : null,
        ]);
    }

    public function form($id = 0)
    {
        abort_unless(auth()->user()->can($id ? 'cargo-edit' : 'cargo-create'), 403);

        return view('cargos.form', ['cargo' => $id ? Cargo::findOrFail($id) : new Cargo]);
    }

    public function store(Request $request, $id = 0)
    {
        abort_unless(auth()->user()->can($id ? 'cargo-edit' : 'cargo-create'), 403);
        $cargo = $id ? Cargo::findOrFail($id) : new Cargo;

        $dados = $request->all();
        foreach (['faixa_min', 'faixa_max'] as $campo) {
            $dados[$campo] = ($dados[$campo] ?? '') === '' ? null : str_replace(',', '.', (string) $dados[$campo]);
        }

        $validos = $this->validarFormulario($request, $dados, [
            'nome' => ['required', 'string', 'max:255', Rule::unique('cargos', 'nome')->ignore($cargo->id)],
            'descricao' => ['nullable', 'string', 'max:1000'],
            'faixa_min' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'faixa_max' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99', 'gte:faixa_min'],
            'ativo' => ['nullable', 'boolean'],
        ], ['nome' => 'nome do cargo', 'descricao' => 'descrição', 'faixa_min' => 'faixa mínima', 'faixa_max' => 'faixa máxima']);

        $cargo->fill([
            'nome' => trim($validos['nome']),
            'descricao' => $validos['descricao'] ?? null,
            'faixa_min' => $validos['faixa_min'] ?? null,
            'faixa_max' => $validos['faixa_max'] ?? null,
            'ativo' => $validos['ativo'] ?? $cargo->ativo ?? true,
        ])->save();

        return response()->json(['success' => true, 'message' => 'Cargo salvo.', 'data' => []]);
    }

    public function delete($id)
    {
        $cargo = Cargo::findOrFail($id);

        if ($cargo->colaboradores()->exists()) {
            return response()->json(['success' => false, 'message' => 'Há colaboradores neste cargo. Desative o cargo em vez de excluir.', 'data' => null], 400);
        }

        $cargo->delete();

        return response()->json(['success' => true, 'message' => 'Cargo excluído.', 'data' => null], 201);
    }

    private function dados(Request $request)
    {
        $query = $this->filtrarCadastro(Cargo::query(), $request, null, ['nome'])->withCount('colaboradores');

        return DataTables::of($query)
            ->addColumn('faixa', fn (Cargo $c) => self::faixa($c))
            ->addColumn('colaboradores', fn (Cargo $c) => $c->colaboradores_count)
            ->addColumn('situacao', fn (Cargo $c) => view('cadastros._situacao', ['ativo' => $c->ativo]))
            ->addColumn('action', fn (Cargo $c) => view('cargos._acoes', ['cargo' => $c]))
            ->rawColumns(['situacao', 'action'])
            ->only(['nome', 'faixa', 'colaboradores', 'situacao', 'action'])
            ->make(true);
    }

    /** "R$ 3.000,00 a R$ 5.000,00", "a partir de …", "até …" ou "—". */
    public static function faixa(Cargo $cargo): string
    {
        $reais = fn ($valor) => 'R$ '.number_format((float) $valor, 2, ',', '.');

        return match (true) {
            $cargo->faixa_min !== null && $cargo->faixa_max !== null => $reais($cargo->faixa_min).' a '.$reais($cargo->faixa_max),
            $cargo->faixa_min !== null => 'a partir de '.$reais($cargo->faixa_min),
            $cargo->faixa_max !== null => 'até '.$reais($cargo->faixa_max),
            default => '—',
        };
    }
}
