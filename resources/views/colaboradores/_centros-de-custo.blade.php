{{-- Centros de custo do colaborador, com vigência e a parte "Fora do UAU" (E1 fatia 7d). --}}
<h6 class="text-semibold">Centros de custo</h6>
@if ($centrosVigentes->isEmpty())
    <p class="text-muted">Sem centro de custo vigente.</p>
@else
    <div class="table-responsive">
        <table class="table table-sm" id="centros-vigentes">
            <thead><tr><th>Centro de custo</th><th class="text-end">%</th></tr></thead>
            <tbody>
            @foreach ($centrosVigentes as $linha)
                <tr>
                    <td>
                        {{ $linha->rotulo() }}
                        @if ($linha->obra && ! $linha->obra->ativo)
                            <span class="badge text-bg-warning ms-1" title="A obra foi encerrada ou ficou inativa no UAU. Altere o rateio.">obra inativa</span>
                        @endif
                    </td>
                    <td class="text-end text-nowrap">{{ number_format((float) $linha->percentual, 2, ',', '.') }}%</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <p class="text-muted small">Desde {{ $centrosVigentes->first()->inicio->format('d/m/Y') }}. O sistema paga 100% do valor; a parte "Fora do UAU" é só a divisão do custo.</p>
@endif

@if ($vigenciasDeCentros->count() > 1 || ($vigenciasDeCentros->count() === 1 && $centrosVigentes->isEmpty()))
    <details class="mb-2">
        <summary class="small">Histórico do rateio</summary>
        <table class="table table-sm small mt-1">
            <thead><tr><th>De</th><th>Até</th><th>Centros de custo</th></tr></thead>
            <tbody>
            @foreach ($vigenciasDeCentros as $inicio => $linhas)
                <tr>
                    <td class="text-nowrap">{{ $linhas->first()->inicio->format('d/m/Y') }}</td>
                    <td class="text-nowrap">{{ $linhas->first()->fim?->copy()->subDay()->format('d/m/Y') ?? 'atual' }}</td>
                    <td>{{ $linhas->map(fn ($l) => $l->rotulo().': '.number_format((float) $l->percentual, 2, ',', '.').'%')->implode('; ') }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </details>
@endif

@permission('colaborador-edit')
    <button type="button" class="btn btn-outline-primary btn-sm mb-2" id="abrir-rateio">Alterar rateio</button>
    <form id="form-rateio" class="border rounded p-2 mb-3 d-none" action="{{ route('colaborador.centros-de-custo.store', $colaborador->id) }}">
        <div id="linhas-rateio"></div>
        <button type="button" class="btn btn-link btn-sm p-0" id="nova-linha-rateio">+ Incluir obra</button>
        <div class="d-flex justify-content-between small mt-2">
            <span>Soma das obras: <strong id="soma-rateio">0,00%</strong></span>
            <span>Fora do UAU: <strong id="resto-rateio">100,00%</strong></span>
        </div>
        <div class="row g-2 mt-1 align-items-end">
            <div class="col-sm-7" id="campo-descricao-fora">
                <label for="rateio-descricao" class="small text-semibold">De onde vem a parte fora do UAU (opcional)</label>
                <input id="rateio-descricao" type="text" name="descricao" maxlength="255" class="form-control form-control-sm"
                       value="{{ $centrosVigentes->firstWhere('obra_id', null)?->descricao }}">
            </div>
            <div class="col-sm-3">
                <label for="rateio-inicio" class="small text-semibold">A partir de</label>
                <input id="rateio-inicio" type="date" name="inicio" required class="form-control form-control-sm" value="{{ now()->toDateString() }}">
            </div>
            <div class="col-sm-2"><button type="submit" class="btn btn-primary btn-sm w-100">Salvar</button></div>
        </div>
    </form>
    <template id="modelo-linha-rateio">
        <div class="row g-2 mb-1 linha-rateio">
            <div class="col-8">
                <select class="form-select form-select-sm" data-campo="obra_id" aria-label="Obra">
                    <option value="">Escolha a obra</option>
                    @foreach ($obrasParaRateio as $obra)
                        <option value="{{ $obra->id }}">{{ \App\Models\ColaboradorObra::rotuloDaObra($obra) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-3">
                <input type="number" step="0.01" min="0.01" max="100" class="form-control form-control-sm" data-campo="percentual" aria-label="Percentual" placeholder="%">
            </div>
            <div class="col-1"><button type="button" class="btn btn-link btn-sm text-danger p-0 remover-linha" aria-label="Remover">&times;</button></div>
        </div>
    </template>
    <script type="application/json" id="rateio-atual">@json($centrosVigentes->whereNotNull('obra_id')->filter(fn ($l) => $l->obra?->ativo)->map(fn ($l) => ['obra_id' => $l->obra_id, 'percentual' => (float) $l->percentual])->values())</script>
@endpermission
