<?php

namespace App\Http\Controllers\Cadastros;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Pessoas\ImportacaoPessoaController;
use App\Models\ImportacaoPessoa;
use App\Models\PessoaFisica;
use App\Models\PessoaJuridica;
use App\Support\Documento;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Yajra\DataTables\DataTables;
use Yajra\DataTables\Html\Builder;

/**
 * Tela única de pessoas físicas e jurídicas, com a carga por planilha num modal
 * (fatia 7b). Detalhes e formulários continuam nos controllers de PF e PJ.
 */
class PessoaController extends Controller
{
    use FiltraCadastro;

    public const TIPOS = ['todas' => 'Todas', 'pf' => 'Pessoas físicas', 'pj' => 'Pessoas jurídicas'];

    public function index(Request $request, Builder $builder)
    {
        if ($request->ajax()) {
            return $this->dados($request);
        }

        $html = $builder->columns([
            ['data' => 'tipo', 'name' => 'tipo', 'title' => 'Tipo'],
            ['data' => 'documento', 'name' => 'documento', 'title' => 'CPF/CNPJ', 'class' => 'text-nowrap'],
            ['data' => 'nome', 'name' => 'nome', 'title' => 'Nome / razão social'],
            ['data' => 'email', 'name' => 'email', 'title' => 'E-mail'],
            ['data' => 'telefone', 'name' => 'telefone', 'title' => 'Telefone', 'orderable' => false],
            ['data' => 'situacao', 'name' => 'ativo', 'title' => 'Situação'],
            ['data' => 'sincronizado_em', 'name' => 'sincronizado_em', 'title' => 'Sincronizado em', 'class' => 'text-nowrap'],
            ['data' => 'action', 'name' => 'action', 'title' => '', 'orderable' => false, 'class' => 'td-actions'],
        ])->ajaxWithForm(route('pessoa.index'), '#filtros-cadastro')->parameters($this->parametrosTabela([[2, 'asc']]));

        $usuario = $request->user();
        $importar = $usuario->can('pessoa-importar');

        return view('pessoas.index', [
            'html' => $html,
            'tipos' => self::TIPOS,
            'tipo' => array_key_exists($request->query('tipo'), self::TIPOS) ? $request->query('tipo') : 'todas',
            'situacoes' => self::SITUACOES,
            'criar' => $usuario->can('pessoa-create') ? self::rotasNovo() : null,
            'aviso' => self::aviso(),
            'importar' => $importar,
            'cargas' => $importar ? ImportacaoPessoa::with('criadoPor')->latest('id')->limit(5)->get() : collect(),
            'maxLinhas' => (int) config('uau.planilha.max_linhas'),
        ]);
    }

    private function dados(Request $request)
    {
        $filtros = $request->validate([
            'tipo' => ['nullable', Rule::in(array_keys(self::TIPOS))],
            'busca' => ['nullable', 'string', 'max:100'],
            'situacao' => ['nullable', Rule::in(array_keys(self::SITUACOES))],
        ]);

        $query = DB::query()->fromSub($this->unidas($filtros['tipo'] ?? 'todas'), 'pessoas');

        match ($filtros['situacao'] ?? 'ativos') {
            'ativos' => $query->where('ativo', true),
            'inativos' => $query->where('ativo', false),
            'todos' => null,
        };

        $this->buscar($query, trim($filtros['busca'] ?? ''));

        // A tela sempre manda a ordem; sem ela (chamada direta), por nome.
        if (! $request->has('order')) {
            $query->orderBy('nome');
        }

        $podeEditar = $request->user()->can('pessoa-edit');

        return DataTables::of($query)
            ->editColumn('tipo', fn ($p) => $p->tipo === 'pf' ? 'Física' : 'Jurídica')
            ->editColumn('documento', fn ($p) => Documento::formatar($p->documento) ?? '—')
            // Na PJ, o nome fantasia vai embaixo da razão social; os dois escapados.
            ->editColumn('nome', fn ($p) => e($p->nome).($p->nome_fantasia ? '<div class="text-muted small">'.e($p->nome_fantasia).'</div>' : ''))
            ->editColumn('email', fn ($p) => $p->email ?? '—')
            ->editColumn('telefone', fn ($p) => $p->telefone ?? '—')
            ->addColumn('situacao', fn ($p) => view('cadastros._situacao', ['ativo' => (bool) $p->ativo]))
            ->editColumn('sincronizado_em', fn ($p) => $p->sincronizado_em ? Carbon::parse($p->sincronizado_em)->format('d/m/Y H:i') : '—')
            ->addColumn('action', function ($p) use ($podeEditar) {
                $prefixo = $p->tipo === 'pf' ? 'pessoa-fisica' : 'pessoa-juridica';

                return view('cadastros._detalhes', [
                    'url' => route("{$prefixo}.show", $p->id),
                    'editar' => $podeEditar ? route("{$prefixo}.form", $p->id) : null,
                ]);
            })
            ->rawColumns(['nome', 'situacao', 'action'])
            ->only(['tipo', 'documento', 'nome', 'email', 'telefone', 'situacao', 'sincronizado_em', 'action'])
            ->make(true);
    }

    /**
     * Para onde vão os botões Nova PF e Nova PJ: com a busca no UAU (E2), ela vem
     * antes do formulário; sem ela, direto ao formulário.
     *
     * @return array{pf: string, pj: string}
     */
    private static function rotasNovo(): array
    {
        return Route::has('busca-uau.form')
            ? ['pf' => route('busca-uau.form', 'pessoa-fisica'), 'pj' => route('busca-uau.form', 'pessoa-juridica')]
            : ['pf' => route('pessoa-fisica.form'), 'pj' => route('pessoa-juridica.form')];
    }

    /** Explica de onde vêm as pessoas e se o que é cadastrado aqui vai para o UAU (E2). */
    private static function aviso(): string
    {
        $gravaNoUau = class_exists(\App\Actions\Uau\EnviarPessoa::class) && \App\Actions\Uau\EnviarPessoa::habilitada();

        return $gravaNoUau
            ? 'Pessoas vindas do UAU se atualizam na sincronização diária. As cadastradas ou alteradas aqui são gravadas no UAU nessa mesma sincronização.'
            : 'Pessoas vindas do UAU se atualizam na sincronização diária; as cadastradas aqui ficam só neste sistema até a gravação no UAU ser ligada.';
    }

    /** PF e PJ com as mesmas colunas, sem as excluídas (D7b.1). */
    private function unidas(string $tipo): Query
    {
        $colunas = fn (string $sigla, string $documento, string $nome, string $fantasia) => [
            DB::raw("'{$sigla}' as tipo"), 'id', "{$documento} as documento", "{$nome} as nome",
            DB::raw("{$fantasia} as nome_fantasia"), 'email', 'telefone', 'ativo', 'sincronizado_em',
        ];

        $fisicas = PessoaFisica::query()->select($colunas('pf', 'cpf', 'nome', 'null'))->toBase();
        $juridicas = PessoaJuridica::query()->select($colunas('pj', 'cnpj', 'razao_social', 'nome_fantasia'))->toBase();

        return match ($tipo) {
            'pf' => $fisicas,
            'pj' => $juridicas,
            default => $fisicas->unionAll($juridicas),
        };
    }

    /** As regras de busca da fatia 7 (D7.2 e D7.3), sobre a subconsulta. */
    private function buscar(Query $query, string $busca): void
    {
        if ($busca === '') {
            return;
        }

        $digitos = Documento::digitos($busca) ?? '';
        if (preg_match('#^[\d.\-/\s]+$#', $busca) && strlen($digitos) >= 3) {
            $query->where('documento', 'like', $digitos.'%');

            return;
        }

        $termo = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $busca).'%';
        $query->where(fn (Query $q) => $q
            ->whereRaw("nome like ? escape '!'", [$termo])
            ->orWhereRaw("nome_fantasia like ? escape '!'", [$termo]));
    }

    /** Resumo de uma carga para o modal (o mesmo texto do histórico). */
    public static function resumoDaCarga(ImportacaoPessoa $carga): string
    {
        return ImportacaoPessoaController::resumoCurto($carga->resumoAtual());
    }
}
