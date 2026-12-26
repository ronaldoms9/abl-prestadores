{{--
    Ações do envio ao UAU na tela da PF/PJ (E2 fatia 4): "Enviar de novo" depois
    de um erro e a tabela do conflito com as duas escolhas. Recebe $registro
    (PF ou PJ) e $recarregarUrl (a própria tela, para reabrir o modal).
--}}
@php
    $envio = $registro->uau_envio;
    $conflito = $envio === \App\Enums\EnvioUau::Conflito ? $registro->uau_conflito : null;
    $apelido = $registro->getMorphClass();
@endphp

@permission('pessoa-edit')
    @if ($envio === \App\Enums\EnvioUau::Erro)
        <div class="mb-3">
            <button type="button" class="btn btn-outline-primary btn-sm" data-envio-uau="{{ route('pessoa-uau.enviar', [$apelido, $registro->id]) }}">
                <i class="fa fa-upload"></i> Enviar ao UAU de novo
            </button>
        </div>
    @endif
@endpermission

@if (is_array($conflito))
    <div class="alert alert-danger">
        <strong>Conflito com o UAU.</strong> {{ $conflito['motivo'] ?? '' }}
        A pessoa não foi enviada. Confira as diferenças e escolha qual cadastro vale.
    </div>
    <div class="table-responsive mb-3">
        <table class="table table-sm table-bordered mb-0">
            <thead>
                <tr><th>Campo</th><th>Neste sistema</th><th>No UAU (código {{ $conflito['codigo'] }})</th></tr>
            </thead>
            <tbody>
                @forelse ($conflito['campos'] ?? [] as $campo)
                    <tr>
                        <td>{{ \App\Integrations\Uau\Mappers\RetratoPessoa::ROTULOS[$campo] ?? $campo }}</td>
                        <td>{{ \App\Integrations\Uau\Mappers\RetratoPessoa::exibir($campo, $conflito['sistema'][$campo] ?? null) }}</td>
                        <td>{{ \App\Integrations\Uau\Mappers\RetratoPessoa::exibir($campo, $conflito['uau'][$campo] ?? null) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-muted">Os campos são iguais; escolha um lado para ligar a pessoa ao cadastro do UAU.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @permission('pessoa-edit')
        <div class="mb-3 d-flex gap-2 flex-wrap">
            <button type="button" class="btn btn-primary btn-sm" data-conflito-uau="{{ route('pessoa-uau.conflito', [$apelido, $registro->id]) }}" data-lado="sistema"
                data-confirma="Enviar ao UAU os dados deste sistema, por cima dos que estão lá?">
                Usar o deste sistema
            </button>
            <button type="button" class="btn btn-outline-primary btn-sm" data-conflito-uau="{{ route('pessoa-uau.conflito', [$apelido, $registro->id]) }}" data-lado="uau"
                data-confirma="Trocar os dados desta pessoa pelos do UAU?">
                Usar o do UAU
            </button>
        </div>
    @endpermission
@endif

@push('scripts')
<script>
    (() => {
        const recarregar = () => requestIntoModal(@json($recarregarUrl));
        const ok = (r) => { showNotify('Sucesso', r.data.message); recarregar(); };
        const falha = (e) => showNotify('Atenção', e.response?.data?.message || 'Ocorreu um erro, informe à administração.', 'error');
        document.querySelectorAll('[data-envio-uau]').forEach((b) => b.addEventListener('click', () => {
            axios.post(b.dataset.envioUau, {}).then(ok).catch(falha);
        }));
        document.querySelectorAll('[data-conflito-uau]').forEach((b) => b.addEventListener('click', () => {
            if (!confirm(b.dataset.confirma)) return;
            axios.post(b.dataset.conflitoUau, { lado: b.dataset.lado }).then(ok).catch(falha);
        }));
    })();
</script>
@endpush
