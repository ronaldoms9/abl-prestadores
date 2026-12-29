<?php

namespace App\Http\Controllers\Cadastros;

use App\Actions\Cadastros\SalvarPessoaFisica;
use App\Http\Controllers\Controller;
use App\Models\DocumentoTipo;
use App\Models\PessoaFisica;
use App\Rules\Cpf;
use App\Support\Documento;
use App\Support\RegrasCadastro;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;

/** Detalhes e cadastro de pessoas físicas; a lista é a tela única de pessoas (fatia 7b). */
class PessoaFisicaController extends Controller
{
    use ValidaFormulario;

    public function form(Request $request, $id = 0)
    {
        $pessoa = $id ? PessoaFisica::with(['dadosBancarios', 'chavesPix'])->findOrFail($id) : new PessoaFisica;
        $this->autorizarEscrita((bool) $id);

        // Vindo da busca no UAU (E2 fatia 4a, D4a.5): CPF já preenchido e o motivo do aviso.
        $cpf = Documento::digitos((string) $request->query('documento'));
        if (! $id && Cpf::valido($cpf)) {
            $pessoa->cpf = $cpf;
        }

        return view('cadastros.pessoas-fisicas.form', ['pessoa' => $pessoa, 'buscaUau' => $id ? null : $request->query('uau')]);
    }

    public function store(Request $request, SalvarPessoaFisica $salvar, $id = 0)
    {
        $this->autorizarEscrita((bool) $id);
        $pessoa = $id ? PessoaFisica::findOrFail($id) : null;

        $dados = $request->all();
        $dados['cpf'] = Documento::digitos($dados['cpf'] ?? null);

        $validos = $this->validarFormulario($request, $dados, [
            'cpf' => ['required', new Cpf, Rule::unique('pessoas_fisicas', 'cpf')->ignore($pessoa?->id)],
            'nome' => ['required', 'string', 'max:255'],
            'nascimento' => ['nullable', 'date', 'before:today'],
            'email' => ['nullable', 'email', 'max:255'],
            'telefone' => ['nullable', 'regex:/^[\d\s().+-]{8,20}$/'],
            'ativo' => ['nullable', 'boolean'],
        ] + RegrasCadastro::endereco() + RegrasCadastro::dadosBancarios() + RegrasCadastro::chavesPix(), [
            'cpf' => 'CPF',
            'nome' => 'nome',
            'nascimento' => 'nascimento',
            'email' => 'e-mail',
            'telefone' => 'telefone',
        ]);

        $erros = RegrasCadastro::errosChavePix($validos['chaves_pix'] ?? []);
        abort_if($erros !== [], response()->json(['success' => false, 'message' => implode(' ', $erros), 'data' => null], 422));

        $salvar->executar($pessoa, $validos);

        return response()->json(['success' => true, 'message' => 'Pessoa física salva.', 'data' => []]);
    }

    /** Busca por nome ou CPF, para escolher a pessoa física responsável de uma PJ. */
    public function buscar(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $digitos = Documento::digitos($q);

        $pessoas = PessoaFisica::query()
            ->ativos()
            ->when($q !== '', fn ($query) => $query->where(function ($w) use ($q, $digitos) {
                $w->where('nome', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%');
                if ($digitos !== null && strlen($digitos) >= 3) {
                    $w->orWhere('cpf', 'like', $digitos.'%');
                }
            }))
            ->orderBy('nome')
            ->limit(15)
            ->get(['id', 'nome', 'cpf']);

        return response()->json($pessoas->map(fn (PessoaFisica $p) => [
            'id' => $p->id,
            'texto' => $p->nome.' · '.$p->cpf_formatado,
        ])->values());
    }

    private function autorizarEscrita(bool $edicao): void
    {
        abort_unless(auth()->user()->can($edicao ? 'pessoa-edit' : 'pessoa-create'), 403);
    }

    public function show($id)
    {
        $usuario = auth()->user();

        return view('cadastros.pessoas-fisicas.show', [
            'pessoa' => PessoaFisica::query()
                ->when($usuario->can('documento-list'), fn ($q) => $q->with(['documentos' => fn ($d) => $d->orderByRaw('validade is null')->orderBy('validade'), 'documentos.tipoDocumento']))
                ->with(['pessoasJuridicasSugeridas', 'responsabilidades' => fn ($q) => $q->vigentes(), 'responsabilidades.pessoaJuridica', 'dadosBancarios', 'chavesPix', 'activities' => fn ($q) => $q->latest('id')->limit(15), 'activities.causer'])
                ->findOrFail($id),
            'tiposDocumento' => $usuario->can('documento-edit') ? DocumentoTipo::paraDono('pessoa-fisica')->orderBy('nome')->get() : null,
        ]);
    }
}
