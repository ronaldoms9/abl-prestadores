@extends('layouts.app', ['title' => 'Pessoas'])

{{-- Tela única de pessoas físicas e jurídicas, com a carga por planilha num modal (fatia 7b). --}}
@section('content')
    <div class="container-fluid">
        <div class="row">
            <div class="col">
                <div class="card shadow">
                    <div class="card-header border-0">
                        <form id="filtros-cadastro" class="row g-2 align-items-end" onsubmit="return false">
                            <div class="col-sm-6 col-lg-4">
                                <label for="busca" class="small text-semibold">Buscar</label>
                                <input id="busca" type="search" name="busca" class="form-control form-control-sm"
                                       placeholder="Nome, razão social, nome fantasia, CPF ou CNPJ" autocomplete="off">
                            </div>
                            <div class="col-sm-6 col-lg-2">
                                <label for="tipo" class="small text-semibold">Tipo</label>
                                <select id="tipo" name="tipo" class="form-select form-select-sm">
                                    @foreach ($tipos as $valor => $rotulo)
                                        <option value="{{ $valor }}" @selected($valor === $tipo)>{{ $rotulo }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-sm-6 col-lg-2">
                                <label for="situacao" class="small text-semibold">Situação</label>
                                <select id="situacao" name="situacao" class="form-select form-select-sm">
                                    @foreach ($situacoes as $valor => $rotulo)
                                        <option value="{{ $valor }}">{{ $rotulo }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </form>

                        @if ($criar || $importar)
                            <div class="mt-2 d-flex flex-wrap gap-2" id="acoes-pessoas">
                                @if ($criar)
                                    <a href="javascript:requestIntoModal('{{ route('pessoa-fisica.form') }}')" class="btn btn-primary btn-sm">
                                        <i class="fa fa-plus"></i> Nova pessoa física
                                    </a>
                                    <a href="javascript:requestIntoModal('{{ route('pessoa-juridica.form') }}')" class="btn btn-primary btn-sm">
                                        <i class="fa fa-plus"></i> Nova pessoa jurídica
                                    </a>
                                @endif
                                @if ($importar)
                                    <button type="button" class="btn btn-outline-primary btn-sm" id="abrir-planilha">
                                        <i class="bi bi-upload"></i> Carregar planilha
                                    </button>
                                @endif
                            </div>
                        @endif
                        <p class="text-muted small mb-0 mt-2">
                            Pessoas vindas do UAU se atualizam na sincronização diária; as cadastradas aqui ficam só neste sistema até a gravação no UAU ser ligada.
                        </p>
                    </div>

                    <div class="card-body">
                        <div class="table-responsive pr-2 pl-2">
                            {!! $html->table(['style' => 'width: 100%'], true) !!}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if ($importar)
        <div id="modal-planilha" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="titulo-planilha">
            <div class="modal-dialog modal-lg" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="titulo-planilha">Carregar planilha de pessoas</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted small mb-3">
                            Planilha .xlsx ou .csv com as colunas <strong>cpf</strong> e <strong>cnpj</strong> na primeira linha,
                            até {{ number_format($maxLinhas, 0, ',', '.') }} linhas e 2 MB. Cada linha pode ter o CPF, o CNPJ ou os dois;
                            com os dois, o sistema sugere o vínculo entre a pessoa e a empresa dela. Carregar a mesma planilha de novo não duplica nada.
                        </p>
                        <form method="POST" action="{{ route('importacao-pessoa.store') }}" enctype="multipart/form-data"
                              class="row g-2 align-items-end">
                            @csrf
                            <div class="col-md-7">
                                <label for="arquivo" class="small text-semibold">Planilha</label>
                                <input id="arquivo" type="file" name="arquivo" accept=".xlsx,.csv" required
                                       class="form-control @error('arquivo') is-invalid @enderror">
                                @error('arquivo')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-md-5 d-flex gap-2">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-upload"></i> Carregar
                                </button>
                                <a href="{{ route('importacao-pessoa.modelo') }}" class="btn btn-link">
                                    <i class="bi bi-download"></i> Baixar modelo
                                </a>
                            </div>
                        </form>

                        <h6 class="mt-4 mb-2">Últimas cargas</h6>
                        @if ($cargas->isEmpty())
                            <p class="text-muted small mb-0">Nenhuma carga ainda.</p>
                        @else
                            <div class="table-responsive">
                                <table class="table table-sm mb-2" id="ultimas-cargas">
                                    <thead>
                                        <tr><th>Data</th><th>Arquivo</th><th>Situação</th><th>Resultado</th><th></th></tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($cargas as $carga)
                                            <tr>
                                                <td class="text-nowrap">{{ $carga->created_at->format('d/m/Y H:i') }}</td>
                                                <td>{{ $carga->nome_original }}</td>
                                                <td>{{ $carga->status->rotulo() }}</td>
                                                <td class="small">{{ \App\Http\Controllers\Cadastros\PessoaController::resumoDaCarga($carga) }}</td>
                                                <td><a href="{{ route('importacao-pessoa.show', $carga->id) }}">Ver resultado</a></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                        <a href="{{ route('importacao-pessoa.index') }}" class="small">Todas as cargas</a>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endsection

@push('js')
    {!! $html->scripts() !!}
    <script>
        (() => {
            const recarregar = () => $('#dataTableBuilder').DataTable().ajax.reload();
            let espera;
            $('#filtros-cadastro').on('change', recarregar);
            $('#busca').on('input', () => { clearTimeout(espera); espera = setTimeout(recarregar, 400); });

            $('#abrir-planilha').on('click', () => $('#modal-planilha').modal('show'));
            @error('arquivo')
                $(() => $('#modal-planilha').modal('show'));
            @enderror
        })();
    </script>
@endpush
