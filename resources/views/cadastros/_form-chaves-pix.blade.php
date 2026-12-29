{{-- Chaves PIX da pessoa (espelho do UAU: ligadas à PF ou PJ, independentes de conta bancária). --}}
@php
    $chaves = $pessoa->chavesPix ?? collect();
    $linhasPix = $chaves->map(fn ($c) => [
        'id' => $c->id, 'tipo' => $c->tipo->value, 'chave' => $c->chave,
        'principal' => $c->principal, 'ativo' => $c->ativo,
    ])->values();
    $tiposPix = \App\Enums\TipoChavePix::cases();
@endphp
<h6 class="text-semibold mt-2">Chaves PIX</h6>
<div id="pix-lista"></div>
<button type="button" id="pix-add" class="btn btn-outline-primary btn-sm mb-2"><i class="fa fa-plus"></i> Adicionar chave PIX</button>

<template id="pix-modelo">
    <div class="border rounded p-2 mb-2 pix-linha">
        <input type="hidden" data-campo="id">
        <div class="row align-items-end">
            <div class="col-sm-3 form-group"><label class="small text-semibold">Tipo</label>
                <select class="form-select" data-campo="tipo">
                    @foreach ($tiposPix as $t)<option value="{{ $t->value }}">{{ $t->rotulo() }}</option>@endforeach
                </select>
            </div>
            <div class="col-sm-5 form-group"><label class="small text-semibold">Chave PIX</label><input type="text" class="form-control" data-campo="chave" required></div>
            <div class="col-sm-2 form-group">
                <div class="form-check"><input class="form-check-input" type="radio" name="pix_principal" data-campo="principal"><label class="form-check-label small">Padrão</label></div>
            </div>
            <div class="col-sm-1 form-group">
                <input type="hidden" value="0" data-campo-ativo-hidden>
                <div class="form-check"><input class="form-check-input" type="checkbox" value="1" data-campo="ativo" checked><label class="form-check-label small">Ativa</label></div>
            </div>
            <div class="col-sm-1 form-group text-end"><button type="button" class="btn btn-link text-danger btn-sm acao-icone" data-remover title="Remover" aria-label="Remover"><i class="bi bi-trash"></i></button></div>
        </div>
    </div>
</template>

@push('scripts')
<script>
    (() => {
        const lista = document.getElementById('pix-lista');
        const modelo = document.getElementById('pix-modelo');
        const inicial = @json($linhasPix);

        const renumerar = () => {
            lista.querySelectorAll('.pix-linha').forEach((linha, i) => {
                const ativoHidden = linha.querySelector('[data-campo-ativo-hidden]');
                if (ativoHidden) ativoHidden.name = `chaves_pix[${i}][ativo]`;
                linha.querySelectorAll('[data-campo]').forEach((el) => {
                    const campo = el.dataset.campo;
                    if (campo === 'principal') { el.value = i; return; }
                    el.name = `chaves_pix[${i}][${campo}]`;
                });
            });
            if (lista.querySelector('[data-campo=principal]') && !lista.querySelector('[data-campo=principal]:checked')) {
                lista.querySelector('[data-campo=principal]').checked = true;
            }
        };
        const adicionar = (d = {}) => {
            const no = modelo.content.firstElementChild.cloneNode(true);
            no.querySelectorAll('[data-campo]').forEach((el) => {
                const v = d[el.dataset.campo];
                if (el.dataset.campo === 'principal') { el.checked = !!v; return; }
                if (el.dataset.campo === 'ativo') { el.checked = v === undefined ? true : !!v; return; }
                if (v !== undefined && v !== null) el.value = v;
            });
            no.querySelector('[data-remover]').addEventListener('click', () => { no.remove(); renumerar(); });
            lista.appendChild(no);
            renumerar();
        };
        document.getElementById('pix-add').addEventListener('click', () => adicionar());
        inicial.forEach(adicionar);
    })();
</script>
@endpush
