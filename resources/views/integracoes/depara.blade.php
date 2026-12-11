@extends('layouts.app', ['title' => 'De-para do UAU'])

@section('content')
<div class="container-fluid">
    <div class="card shadow">
        <div class="card-header border-0">
            <h5 class="mb-1">De-para do UAU</h5>
            <p class="text-muted small mb-0">
                Códigos do UAU usados no título a pagar de cada nota aprovada. Vale primeiro o código da obra e, sem ele, o de "Todas as obras".
                Insumo e unidade são obrigatórios: sem eles, o título fica com erro e não vai ao UAU.
            </p>
        </div>
        <div class="card-body">
            @permission('uau-depara-editar')
            <form method="post" action="{{ route('uau-depara.store') }}" class="row g-2 align-items-end mb-4">
                @csrf
                <div class="col-sm-4 col-lg-3">
                    <label for="tipo" class="small text-semibold">Tipo</label>
                    <select id="tipo" name="tipo" class="form-select form-select-sm" required>
                        @foreach ($tipos as $tipo => [$rotulo, $obrigatorio])
                            <option value="{{ $tipo }}" @selected(old('tipo') === $tipo)>{{ $rotulo }}{{ $obrigatorio ? ' (obrigatório)' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-4 col-lg-4">
                    <label for="chave_local" class="small text-semibold">Obra</label>
                    <select id="chave_local" name="chave_local" class="form-select form-select-sm" required>
                        <option value="*">Todas as obras</option>
                        @foreach ($obras as $obra)
                            <option value="{{ $obra->id }}" @selected(old('chave_local') === (string) $obra->id)>{{ $obra->uau_codigo }} · {{ $obra->descricao }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-2 col-lg-2">
                    <label for="codigo_uau" class="small text-semibold">Código no UAU</label>
                    <input id="codigo_uau" name="codigo_uau" maxlength="50" class="form-control form-control-sm" value="{{ old('codigo_uau') }}" required>
                </div>
                <div class="col-sm-2 col-lg-2">
                    <button class="btn btn-primary btn-sm"><i class="fa fa-plus"></i> Incluir</button>
                </div>
                @if ($errors->any())
                    <div class="col-12 text-danger small">{{ implode(' ', $errors->all()) }}</div>
                @endif
            </form>
            @endpermission

            @if ($linhas->isEmpty())
                <p class="text-muted mb-0">Nenhum código cadastrado. Os títulos ficarão com erro até o insumo e a unidade serem informados.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead><tr><th>Tipo</th><th>Obra</th><th>Código no UAU</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($linhas as $linha)
                            <tr>
                                <td>{{ $tipos[$linha->tipo][0] ?? $linha->tipo }}</td>
                                <td>{{ $linha->chave_local === '*' ? 'Todas as obras' : ($nomesObras[$linha->chave_local] ?? 'Obra '.$linha->chave_local) }}</td>
                                <td><code>{{ $linha->codigo_uau }}</code></td>
                                <td class="text-end">
                                    <form method="post" action="{{ route('uau-depara.destroy', $linha->id) }}" onsubmit="return confirm('Excluir este código?')">
                                        @csrf @method('delete')
                                        <button class="btn btn-link btn-sm text-danger p-0">Excluir</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
