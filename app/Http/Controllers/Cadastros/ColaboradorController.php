<?php

namespace App\Http\Controllers\Cadastros;

use App\Actions\Beneficios\BeneficioVigente;
use App\Actions\Cadastros\DefinirCentrosDeCusto;
use App\Actions\Cadastros\SalvarColaborador;
use App\Models\Beneficio;
use App\Support\Admissao\ItensAutomaticos;
use App\Models\ContratoModelo;
use App\Actions\Documentos\DocumentosAVencer;
use App\Actions\Qualificacoes\SituacaoQualificacoes;
use App\Actions\Equipes\EncerrarVinculo;
use App\Actions\Equipes\VincularColaborador;
use App\Enums\StatusColaborador;
use App\Http\Controllers\Controller;
use App\Models\Cargo;
use App\Models\Colaborador;
use App\Models\ColaboradorEquipe;
use App\Models\DocumentoTipo;
use App\Models\ColaboradorObra;
use App\Models\Empresa;
use App\Models\Equipe;
use App\Models\Obra;
use App\Models\PessoaFisica;
use App\Models\QualificacaoTipo;
use App\Models\VinculoSugerido;
use App\Support\Auditoria;
use App\Support\Documento;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\DataTables;
use Yajra\DataTables\Html\Builder;

/** Colaboradores: a PF ligada à PJ, ao cargo, à empresa contratante, aos centros de custo e às equipes (E2; centros de custo na E1 fatia 7d). */
class ColaboradorController extends Controller
{
    use ValidaFormulario;

    public const SITUACOES = ['abertos' => 'Em pré-admissão e ativos', 'pre_admissao' => 'Pré-admissão', 'ativo' => 'Ativos', 'desligado' => 'Desligados', 'todos' => 'Todos'];

    public function index(Request $request, Builder $builder)
    {
        if ($request->ajax()) {
            return $this->dados($request);
        }

        $html = $builder->columns([
            ['data' => 'nome', 'name' => 'nome', 'title' => 'Colaborador', 'orderable' => false],
            ['data' => 'pessoa_juridica', 'name' => 'pessoa_juridica', 'title' => 'Pessoa jurídica', 'orderable' => false],
            ['data' => 'cargo', 'name' => 'cargo', 'title' => 'Cargo', 'orderable' => false],
            ['data' => 'obra', 'name' => 'obra', 'title' => 'Obra', 'orderable' => false],
            ['data' => 'situacao', 'name' => 'status', 'title' => 'Situação'],
            ['data' => 'action', 'name' => 'action', 'title' => '', 'orderable' => false, 'class' => 'td-actions'],
        ])->ajaxWithForm(route('colaborador.index'), '#filtros-cadastro')->parameters([
            'searching' => false,
            'ordering' => false,
            'language' => ['url' => url('js/datatable.json')],
            'responsive' => true,
            'pageLength' => 25,
        ]);

        return view('cadastros.index', [
            'titulo' => 'Colaboradores',
            'placeholder' => 'Nome, CPF, razão social ou CNPJ',
            'aviso' => 'O gestor vê só os colaboradores das equipes que gere hoje.',
            'html' => $html,
            'situacoes' => self::SITUACOES,
            'novo' => auth()->user()->can('colaborador-create') ? ['rota' => route('colaborador.form'), 'rotulo' => 'Novo colaborador'] : null,
        ]);
    }

    public function show($id)
    {
        $veRemuneracao = auth()->user()->can('remuneracao-list');
        $veBeneficios = auth()->user()->can('beneficio-list');
        $veContratos = auth()->user()->can('contrato-list');
        $gereAdmissao = auth()->user()->can('admissao-gerir');
        $veFerias = auth()->user()->can('ferias-list');

        $colaborador = Colaborador::visiveisPara(auth()->user())
            ->when(auth()->user()->can('qualificacao-list'), fn ($q) => $q->with(['qualificacoes.tipo', 'cargo.exigencias' => fn ($e) => $e->where('obrigatoria', true), 'cargo.exigencias.tipo']))
            ->when(auth()->user()->can('documento-list'), fn ($q) => $q->with(['documentos' => fn ($d) => $d->orderByRaw('validade is null')->orderBy('validade'), 'documentos.tipoDocumento']))
            ->when($veFerias, fn ($q) => $q->with(['feriasPeriodos' => fn ($f) => $f->orderByDesc('aquisitivo_inicio'), 'feriasSolicitacoes' => fn ($f) => $f->orderByDesc('inicio')]))
            ->when($gereAdmissao, fn ($q) => $q->with(['checklistAdmissao' => fn ($l) => $l->orderBy('ordem')->orderBy('id'), 'checklistAdmissao.concluidoPor']))
            ->when($veContratos, fn ($q) => $q->with(['contratos' => fn ($c) => $c->orderBy('id'), 'contratos.modelo']))
            ->when($veBeneficios, fn ($q) => $q->with(['beneficios' => fn ($b) => $b->orderByRaw('fim is not null')->orderByDesc('inicio'), 'beneficios.beneficio']))
            ->when($veRemuneracao, fn ($q) => $q->with(['remuneracoes' => fn ($r) => $r->orderByDesc('vigencia_inicio')->orderByDesc('id')]))
            ->with([
                'pessoaFisica', 'pessoaJuridica', 'cargo', 'empresa', 'obra.empresa',
                'centrosDeCusto' => fn ($q) => $q->orderByDesc('inicio')->orderByRaw('obra_id is null')->orderByDesc('percentual')->orderBy('id'),
                'centrosDeCusto.obra.empresa',
                'centrosDeCusto.pessoaJuridica',
                'vinculosEquipe' => fn ($q) => $q->orderByRaw('fim is not null')->orderByDesc('inicio'),
                'vinculosEquipe.equipe',
                // Quem não vê remuneração também não vê, no histórico, que ela foi definida.
                'activities' => fn ($q) => $q->when(! $veRemuneracao, fn ($w) => $w->where('event', '!=', 'remuneracao-definida'))->latest('id')->limit(15),
                'activities.causer',
            ])
            ->findOrFail($id);

        $equipesLivres = auth()->user()->can('colaborador-edit')
            ? Equipe::ativos()->whereNotIn('id', $colaborador->vinculosEquipe->whereNull('fim')->pluck('equipe_id'))->orderBy('nome')->get()
            : collect();

        $verDocumentos = auth()->user()->can('documento-list');
        $hoje = now()->toDateString();
        $vigencias = $colaborador->centrosDeCusto->groupBy(fn (ColaboradorObra $l) => $l->inicio->toDateString());
        $vigente = $colaborador->centrosDeCusto->filter(fn (ColaboradorObra $l) => $l->inicio->toDateString() <= $hoje && ($l->fim === null || $l->fim->toDateString() > $hoje))->values();

        return view('colaboradores.show', [
            'colaborador' => $colaborador,
            'equipesLivres' => $equipesLivres,
            'tiposDocumento' => auth()->user()->can('documento-edit') ? DocumentoTipo::paraDono('colaborador')->orderBy('nome')->get() : null,
            'tiposQualificacao' => auth()->user()->can('qualificacao-edit') ? QualificacaoTipo::ativos()->orderBy('nome')->get() : null,
            'situacaoQualificacoes' => auth()->user()->can('qualificacao-list') ? app(SituacaoQualificacoes::class)->situacao($colaborador, now(), (int) config('cadastros.alertas.qualificacoes_dias')) : null,
            'admissaoAutomaticos' => $gereAdmissao && $colaborador->status === StatusColaborador::PreAdmissao && $colaborador->checklistAdmissao->isNotEmpty() ? app(ItensAutomaticos::class)->avaliar($colaborador, now()) : [],
            'modelosContrato' => auth()->user()->can('contrato-gerar') ? ContratoModelo::ativos()->orderBy('tipo')->orderBy('nome')->get() : collect(),
            'beneficiosAtuais' => $veBeneficios ? app(BeneficioVigente::class)->listaEm($colaborador, now())->keyBy(fn ($i) => $i['vinculo']->id) : collect(),
            'beneficiosDisponiveis' => auth()->user()->can('colaborador-beneficio-edit') ? Beneficio::ativos()->orderBy('nome')->get() : collect(),
            'vencidos' => $verDocumentos ? app(DocumentosAVencer::class)->vencidosDoColaborador($colaborador, now()) : collect(),
            'centrosVigentes' => $vigente,
            'vigenciasDeCentros' => $vigencias,
            'obrasParaRateio' => auth()->user()->can('colaborador-edit') ? self::obrasParaEscolha($vigente->pluck('obra_id')->all()) : collect(),
        ]);
    }

    public function form($id = 0)
    {
        abort_unless(auth()->user()->can($id ? 'colaborador-edit' : 'colaborador-create'), 403);

        $colaborador = $id
            ? Colaborador::with(['pessoaFisica', 'pessoaJuridica'])->findOrFail($id)
            : new Colaborador(['status' => StatusColaborador::PreAdmissao]);

        return view('colaboradores.form', [
            'colaborador' => $colaborador,
            'cargos' => Cargo::ativos()->orderBy('nome')->get(),
            'empresas' => Empresa::query()->where(fn ($q) => $q->disponiveis()->orWhere('id', $colaborador->empresa_id))->orderBy('razao_social')->get(),
            'obras' => self::obrasParaEscolha([$colaborador->obra_id]),
            'temRateio' => $colaborador->exists && $colaborador->centrosDeCusto()->exists(),
        ]);
    }

    public function store(Request $request, SalvarColaborador $salvar, $id = 0)
    {
        abort_unless(auth()->user()->can($id ? 'colaborador-edit' : 'colaborador-create'), 403);
        $colaborador = $id ? Colaborador::findOrFail($id) : null;

        $validos = $this->validarFormulario($request, $request->all(), [
            'pessoa_fisica_id' => [$colaborador ? 'nullable' : 'required', Rule::exists('pessoas_fisicas', 'id')->whereNull('deleted_at')->where('ativo', true)],
            'pessoa_juridica_id' => ['required', Rule::exists('pessoas_juridicas', 'id')->whereNull('deleted_at')->where('ativo', true)],
            'cargo_id' => ['nullable', Rule::exists('cargos', 'id')->whereNull('deleted_at')->where('ativo', true)],
            'empresa_id' => ['nullable', Rule::exists('empresas', 'id')->whereNull('deleted_at')
                ->where(fn ($q) => $q->where(fn ($w) => $w->where('em_uso', true)->orWhere('id', $colaborador?->empresa_id)))],
            'obra_id' => ['nullable', Rule::exists('obras', 'id')->whereNull('deleted_at')],
        ], [
            'pessoa_fisica_id' => 'pessoa física',
            'pessoa_juridica_id' => 'pessoa jurídica',
            'cargo_id' => 'cargo',
            'empresa_id' => 'empresa',
            'obra_id' => 'centro de custo inicial',
        ]);

        try {
            $salvar->executar($colaborador, $validos);
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => implode(' ', $e->validator->errors()->all()), 'data' => null], 422);
        }

        return response()->json(['success' => true, 'message' => 'Colaborador salvo.', 'data' => []]);
    }

    /** Altera os centros de custo a partir de uma data (só colaborador-edit, D7d.10). */
    public function centrosDeCustoStore(Request $request, DefinirCentrosDeCusto $definir, $id)
    {
        $colaborador = Colaborador::findOrFail($id);

        $validos = $this->validarFormulario($request, $request->all(), [
            'inicio' => ['required', 'date'],
            'obras' => ['required', 'array', 'max:50'],
            'obras.*.obra_id' => ['nullable'],
            'obras.*.percentual' => ['nullable'],
            'empresa_fora_uau_id' => ['nullable', 'integer'],
        ], ['inicio' => 'a partir de', 'obras' => 'obras', 'empresa_fora_uau_id' => 'empresa da parte fora do UAU']);

        try {
            $empresaId = isset($validos['empresa_fora_uau_id']) ? (int) $validos['empresa_fora_uau_id'] : null;
            $definir->executar($colaborador, array_values($validos['obras']), Carbon::parse($validos['inicio']), $empresaId);
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => implode(' ', $e->validator->errors()->all()), 'data' => null], 422);
        }

        return response()->json(['success' => true, 'message' => 'Centros de custo alterados.', 'data' => []]);
    }

    /**
     * Obras em uso e ativas de todas as empresas, como "Empresa · Obra" (D7d.3 e D7h.4),
     * mais as que o colaborador já tem.
     *
     * @param  list<int|null>  $atuais
     */
    private static function obrasParaEscolha(array $atuais = [])
    {
        return Obra::ativos()->where(fn ($q) => $q->emUso()->orWhereIn('id', array_filter($atuais)))->with('empresa')->get()
            ->sortBy(fn (Obra $o) => mb_strtolower(ColaboradorObra::rotuloDaObra($o)))->values();
    }

    /** PJs sugeridas pela carga da planilha para a PF escolhida, ainda não utilizadas. */
    public function sugestoes(Request $request)
    {
        $pessoaFisicaId = (int) $request->query('pessoa_fisica_id');

        $sugestoes = VinculoSugerido::query()
            ->where('pessoa_fisica_id', $pessoaFisicaId)
            ->whereNull('utilizado_em')
            ->with('pessoaJuridica')
            ->get()
            ->filter(fn (VinculoSugerido $v) => $v->pessoaJuridica?->ativo);

        return response()->json($sugestoes->map(fn (VinculoSugerido $v) => [
            'id' => $v->pessoa_juridica_id,
            'texto' => $v->pessoaJuridica->razao_social.' · '.$v->pessoaJuridica->cnpj_formatado,
        ])->values());
    }

    public function equipeStore(Request $request, VincularColaborador $vincular, $id)
    {
        $colaborador = Colaborador::findOrFail($id);

        $validos = $this->validarFormulario($request, $request->all(), [
            'equipe_id' => ['required', Rule::exists('equipes', 'id')->whereNull('deleted_at')],
            'inicio' => ['nullable', 'date'],
        ], ['equipe_id' => 'equipe', 'inicio' => 'data de início']);

        try {
            $vinculo = $vincular->executar($colaborador, Equipe::findOrFail($validos['equipe_id']), isset($validos['inicio']) ? Carbon::parse($validos['inicio']) : null);
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => implode(' ', $e->validator->errors()->all()), 'data' => null], 422);
        }

        Auditoria::registrar('colaborador-equipe-vinculado', $colaborador, ['equipe' => $vinculo->equipe->nome ?? Equipe::find($vinculo->equipe_id)->nome, 'inicio' => $vinculo->inicio->toDateString()]);

        return response()->json(['success' => true, 'message' => 'Colaborador incluído na equipe.', 'data' => []]);
    }

    /** Define em quais obras o colaborador atua e quanto de cada uma, a partir de uma data (E4, fatia 10). */
    public function equipeEncerrar(Request $request, EncerrarVinculo $encerrar, $id)
    {
        $vinculo = ColaboradorEquipe::with(['colaborador', 'equipe'])->findOrFail($id);

        $validos = $this->validarFormulario($request, $request->all(), ['fim' => ['nullable', 'date']], ['fim' => 'data de fim']);

        try {
            $encerrar->executar($vinculo, isset($validos['fim']) ? Carbon::parse($validos['fim']) : null);
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => implode(' ', $e->validator->errors()->all()), 'data' => null], 422);
        }

        Auditoria::registrar('colaborador-equipe-encerrado', $vinculo->colaborador, ['equipe' => $vinculo->equipe->nome, 'fim' => $vinculo->fresh()->fim->toDateString()]);

        return response()->json(['success' => true, 'message' => 'Colaborador retirado da equipe.', 'data' => []]);
    }

    private function dados(Request $request)
    {
        $filtros = $request->validate([
            'busca' => ['nullable', 'string', 'max:100'],
            'situacao' => ['nullable', Rule::in(array_keys(self::SITUACOES))],
        ]);

        $query = Colaborador::query()
            ->visiveisPara(auth()->user())
            ->with(['pessoaFisica', 'pessoaJuridica', 'cargo', 'obra'])
            ->withCount(['centrosDeCustoVigentes as obras_vigentes' => fn ($q) => $q->whereNotNull('obra_id')])
            ->latest('id');

        match ($filtros['situacao'] ?? 'abertos') {
            'abertos' => $query->whereIn('status', StatusColaborador::abertos()),
            'todos' => $query,
            default => $query->where('status', $filtros['situacao']),
        };

        if (($busca = trim($filtros['busca'] ?? '')) !== '') {
            $digitos = Documento::digitos($busca) ?? '';
            $docs = preg_match('#^[\d.\-/\s]+$#', $busca) && strlen($digitos) >= 3;
            $termo = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $busca).'%';

            $query->where(function ($w) use ($docs, $digitos, $termo) {
                if ($docs) {
                    $w->whereHas('pessoaFisica', fn ($q) => $q->where('cpf', 'like', $digitos.'%'))
                        ->orWhereHas('pessoaJuridica', fn ($q) => $q->where('cnpj', 'like', $digitos.'%'));

                    return;
                }
                $w->whereHas('pessoaFisica', fn ($q) => $q->whereRaw("nome like ? escape '!'", [$termo]))
                    ->orWhereHas('pessoaJuridica', fn ($q) => $q->whereRaw("razao_social like ? escape '!'", [$termo])->orWhereRaw("nome_fantasia like ? escape '!'", [$termo]));
            });
        }

        return DataTables::of($query)
            ->addColumn('nome', fn (Colaborador $c) => e($c->pessoaFisica->nome).'<br><small class="text-muted">'.$c->pessoaFisica->cpf_formatado.'</small>')
            ->addColumn('pessoa_juridica', fn (Colaborador $c) => e($c->pessoaJuridica->razao_social).'<br><small class="text-muted">'.$c->pessoaJuridica->cnpj_formatado.'</small>')
            ->addColumn('cargo', fn (Colaborador $c) => e($c->cargo?->nome ?? '—'))
            ->addColumn('obra', fn (Colaborador $c) => e(($c->obra?->descricao ?? '—').($c->obras_vigentes > 1 ? ' (+'.($c->obras_vigentes - 1).')' : '')))
            ->addColumn('situacao', fn (Colaborador $c) => '<span class="badge text-bg-'.($c->status === StatusColaborador::Ativo ? 'success' : ($c->status === StatusColaborador::Desligado ? 'secondary' : 'warning')).'">'.e($c->status->rotulo()).'</span>')
            ->addColumn('action', fn (Colaborador $c) => view('colaboradores._acoes', ['colaborador' => $c]))
            ->rawColumns(['nome', 'pessoa_juridica', 'situacao', 'action'])
            ->only(['nome', 'pessoa_juridica', 'cargo', 'obra', 'situacao', 'action'])
            ->make(true);
    }
}
