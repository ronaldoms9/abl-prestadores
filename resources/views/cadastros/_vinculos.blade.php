{{-- Vínculos entre PF e PJ, da planilha e de responsável, numa lista só (E1, fatia 7g). --}}
@if ($vinculos->isEmpty())
    <p class="text-muted mb-0">{{ $vazio }}</p>
@else
    <table class="table table-sm mb-0">
        <tbody>
            @foreach ($vinculos as $vinculo)
                <tr>
                    <td class="text-nowrap">{{ $documento($vinculo['pessoa']) }}</td>
                    <td>
                        {{ $nome($vinculo['pessoa']) }}
                        @if ($vinculo['desde'])
                            <div class="text-muted small">Responsável desde {{ $vinculo['desde']->format('d/m/Y') }}</div>
                        @endif
                    </td>
                    <td>@include('cadastros._situacao', ['ativo' => $vinculo['pessoa']->ativo])</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
