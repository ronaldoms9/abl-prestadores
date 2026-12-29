@if ($pessoa->chavesPix->isEmpty())
    <p class="text-muted mb-0">Nenhuma chave PIX cadastrada.</p>
@else
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead><tr><th>Tipo</th><th>Chave</th><th>Situação</th><th></th></tr></thead>
            <tbody>
            @foreach ($pessoa->chavesPix as $chave)
                <tr>
                    <td>{{ $chave->tipo->rotulo() }}</td>
                    <td>{{ $chave->chave }}</td>
                    <td>@include('cadastros._situacao', ['ativo' => $chave->ativo])</td>
                    <td>@if ($chave->principal)<span class="badge text-bg-primary">Principal</span>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
