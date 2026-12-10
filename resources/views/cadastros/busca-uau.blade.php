@extends('layouts.modal', ['title' => $titulo, 'size' => 'modal-md'])

{{-- Primeiro passo do cadastro (E2 fatia 4a): procura o documento no sistema e no UAU antes de abrir o formulário. --}}
@section('footer')
    <button type="button" data-bs-dismiss="modal" class="btn btn-link"><i class="fa fa-times"></i> Fechar</button>
    <button type="submit" form="busca-uau-form" class="btn btn-primary pull-right" id="busca-uau-enviar">Continuar <i class="fa fa-arrow-right"></i></button>
@endsection

@section('content')
    <form id="busca-uau-form" action="{{ route('busca-uau.iniciar', $tipo) }}" method="post" autocomplete="off">
        @csrf
        <div class="form-group">
            <label for="busca-uau-documento" class="text-semibold small">{{ $rotulo }}</label>
            <input id="busca-uau-documento" type="text" name="documento" class="form-control" inputmode="numeric" required autofocus
                   placeholder="{{ $rotulo }}, com ou sem máscara">
            <p class="text-muted small mt-2 mb-0">
                Antes de cadastrar, o sistema procura o {{ $rotulo }} aqui e no UAU. Se a pessoa já existir, abre o cadastro dela.
            </p>
        </div>
    </form>

    <div id="busca-uau-andamento" class="alert alert-info small mt-3 mb-0 d-none">
        <i class="fa fa-spinner fa-spin"></i> Consultando o UAU…
    </div>

    <div id="busca-uau-falha" class="alert alert-warning small mt-3 mb-0 d-none">
        <p class="mb-2" data-mensagem></p>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-tentar>Tentar de novo</button>
        <button type="button" class="btn btn-sm btn-primary" data-cadastrar>Cadastrar mesmo assim</button>
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            const form = document.getElementById('busca-uau-form');
            const andamento = document.getElementById('busca-uau-andamento');
            const falha = document.getElementById('busca-uau-falha');
            const enviar = document.getElementById('busca-uau-enviar');
            // Timeout do cliente UAU 90 s e do job 120 s (D4a.6).
            const ESPERA_MAXIMA = 150000;
            let espera = null;

            const parar = () => { clearTimeout(espera); espera = null; };
            const ocupado = (sim) => {
                enviar.disabled = sim;
                andamento.classList.toggle('d-none', !sim);
            };

            const abrir = (dados) => {
                parar();
                if (dados.mensagem) {
                    showNotify('Cadastro', dados.mensagem, 'info');
                }
                if (dados.modal) {
                    requestIntoModal(dados.url);
                } else {
                    window.location = dados.url;
                }
            };

            const mostrarFalha = (mensagem, url) => {
                parar();
                ocupado(false);
                falha.querySelector('[data-mensagem]').textContent = mensagem;
                falha.querySelector('[data-cadastrar]').onclick = () => requestIntoModal(url);
                falha.classList.remove('d-none');
            };

            const tratar = (dados, inicio) => {
                if (dados.situacao === 'consultando') {
                    if (Date.now() - inicio > ESPERA_MAXIMA) {
                        mostrarFalha('O UAU está demorando para responder. Tente de novo ou cadastre mesmo assim, conferindo antes no UAU para não duplicar a pessoa.',
                            dados.novo);
                        return;
                    }
                    espera = setTimeout(() => acompanhar(dados.acompanhar, dados.novo, inicio), 2000);
                    return;
                }
                if (dados.situacao === 'falha') {
                    mostrarFalha(dados.mensagem, dados.url);
                    return;
                }
                abrir(dados);
            };

            const acompanhar = (url, novo, inicio) => {
                // O modal foi fechado ou trocado: não segue consultando.
                if (!document.body.contains(form)) {
                    parar();
                    return;
                }
                axios.get(url)
                    .then(res => tratar({...res.data, acompanhar: url, novo}, inicio))
                    .catch(() => mostrarFalha('Não foi possível acompanhar a consulta ao UAU.', novo));
            };

            const buscar = () => {
                parar();
                falha.classList.add('d-none');
                ocupado(true);
                axios.post(form.action, new FormData(form))
                    .then(res => tratar(res.data, Date.now()))
                    .catch(err => {
                        ocupado(false);
                        showNotify('Atenção', err.response?.data?.message || 'Não foi possível fazer a busca.', 'error');
                    });
            };

            form.addEventListener('submit', (e) => { e.preventDefault(); buscar(); });
            falha.querySelector('[data-tentar]').addEventListener('click', buscar);
        })();
    </script>
@endpush
