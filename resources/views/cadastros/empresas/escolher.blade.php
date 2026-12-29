@extends('layouts.app', ['title' => 'Escolher empresas e obras'])

{{-- Empresas e obras do UAU usadas no sistema (E1 fatia 7h). --}}
@section('content')
    <div class="container-fluid" id="escolha" data-lista="{{ route('empresa-escolha.lista') }}"
         data-atualizar="{{ route('empresa-escolha.atualizar') }}" data-base="{{ route('empresa-escolha.index') }}">
        <div class="card shadow">
            <div class="card-header border-0">
                <p class="text-muted small">
                    Só as empresas e obras em uso são sincronizadas com o UAU e aparecem nos cadastros.
                    Coloque a empresa em uso e, depois, marque as obras dela.
                </p>
                <div class="row g-2 align-items-end">
                    <div class="col-sm-6 col-lg-4">
                        <label for="escolha-busca" class="small text-semibold">Buscar empresa</label>
                        <input id="escolha-busca" type="search" class="form-control form-control-sm" autocomplete="off"
                               placeholder="Código, razão social ou CNPJ">
                    </div>
                    <div class="col-auto">
                        <div class="form-check mb-1">
                            <input id="escolha-so-em-uso" type="checkbox" class="form-check-input">
                            <label for="escolha-so-em-uso" class="form-check-label small">Só as em uso</label>
                        </div>
                    </div>
                    <div class="col-auto ms-auto">
                        <span class="text-muted small me-2" id="escolha-carregado"></span>
                        <button type="button" class="btn btn-outline-primary btn-sm" id="escolha-atualizar">
                            <i class="bi bi-arrow-clockwise"></i> Atualizar lista
                        </button>
                        <a href="{{ route('empresa.index') }}" class="btn btn-link btn-sm">Voltar</a>
                    </div>
                </div>
                <div id="escolha-andamento" class="alert alert-info small mt-3 mb-0 d-none" role="status">
                    <i class="fa fa-spinner fa-spin"></i> Consultando as empresas e obras no UAU…
                </div>
                <div id="escolha-falha" class="alert alert-warning small mt-3 mb-0 d-none" role="alert"></div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm align-middle" id="escolha-empresas">
                        <thead>
                            <tr><th>Código</th><th>Razão social</th><th>CNPJ</th><th>Obras em uso</th><th></th></tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
                <p class="text-muted small mb-0 d-none" id="escolha-vazio">Nenhuma empresa encontrada.</p>
            </div>
        </div>
    </div>
@endsection

@push('js')
    <script>
        (() => {
            const raiz = document.getElementById('escolha');
            const corpo = document.querySelector('#escolha-empresas tbody');
            const busca = document.getElementById('escolha-busca');
            const soEmUso = document.getElementById('escolha-so-em-uso');
            const andamento = document.getElementById('escolha-andamento');
            const falha = document.getElementById('escolha-falha');
            const botaoAtualizar = document.getElementById('escolha-atualizar');
            const url = (codigo, fim = '') => `${raiz.dataset.base}/${codigo}${fim}`;

            let empresas = [];
            let aberta = null; // código da empresa com as obras abertas
            let obras = [];
            let filtroObras = '';

            const normalizar = (t) => String(t ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
            const el = (tag, classe = '', texto = '') => {
                const e = document.createElement(tag);
                e.className = classe;
                e.textContent = texto;
                return e;
            };
            const botao = (classe, texto, acao) => {
                const b = el('button', `btn btn-sm ${classe}`, texto);
                b.type = 'button';
                b.addEventListener('click', () => { b.disabled = true; Promise.resolve(acao()).finally(() => { b.disabled = false; }); });
                return b;
            };
            const avisarErro = (err) => showNotify('Atenção', err.response?.data?.message || 'Não foi possível concluir. Tente de novo.', 'error');

            const visivel = (e) => {
                if (soEmUso.checked && !e.em_uso) return false;
                const termo = normalizar(busca.value.trim());
                if (termo === '') return true;
                const digitos = /^[\d.\-/\s]+$/.test(termo) ? termo.replace(/\D/g, '') : '';
                return normalizar(e.razao_social).includes(termo) || String(e.codigo) === termo
                    || (digitos.length >= 3 && String(e.cnpj ?? '').startsWith(digitos));
            };

            const desenhar = () => {
                const linhas = empresas.filter(visivel);
                corpo.replaceChildren(...linhas.flatMap((e) => {
                    const tr = el('tr', e.em_uso ? 'table-active' : '');
                    tr.append(el('td', '', e.codigo));
                    const nome = el('td', '', e.razao_social);
                    if (!e.na_lista) nome.append(el('span', 'badge text-bg-warning ms-2', 'fora da lista do UAU'));
                    tr.append(nome, el('td', 'text-nowrap', e.cnpj_formatado ?? '—'), el('td', 'text-nowrap', `${e.obras_em_uso} de ${e.obras}`));
                    const acoes = el('td', 'text-end text-nowrap');
                    if (e.em_uso) {
                        acoes.append(
                            botao('btn-outline-primary me-1', aberta === e.codigo ? 'Fechar obras' : 'Obras', () => abrirObras(e)),
                            botao('btn-outline-danger', 'Deixar de usar', () => definirEmpresa(e, false)),
                        );
                    } else {
                        acoes.append(botao('btn-primary', 'Usar', () => definirEmpresa(e, true)));
                    }
                    tr.append(acoes);
                    return aberta === e.codigo && e.em_uso ? [tr, painelObras(e)] : [tr];
                }));
                document.getElementById('escolha-vazio').classList.toggle('d-none', linhas.length > 0);
            };

            const painelObras = (empresa) => {
                const tr = el('tr');
                const td = el('td', 'bg-light p-3');
                td.colSpan = 5;
                const topo = el('div', 'd-flex flex-wrap gap-2 mb-2');
                const campo = el('input', 'form-control form-control-sm');
                campo.type = 'search';
                campo.placeholder = 'Buscar obra por código ou descrição';
                campo.setAttribute('aria-label', 'Buscar obra');
                campo.style.maxWidth = '20rem';
                campo.value = filtroObras;
                const lista = el('div', 'row g-1');
                lista.style.cssText = 'max-height: 360px; overflow: auto';

                const filtradas = () => obras.filter((o) => normalizar(`${o.codigo} ${o.descricao}`).includes(normalizar(filtroObras.trim())));
                const marcar = botao('btn-outline-primary', '', () => definirObras(empresa, filtradas().filter((o) => !o.em_uso), true));
                const desmarcar = botao('btn-outline-secondary', '', () => definirObras(empresa, filtradas().filter((o) => o.em_uso), false));

                const desenharObras = () => {
                    const visiveis = filtradas();
                    const sufixo = filtroObras.trim() ? `as ${visiveis.length} da busca` : 'todas';
                    marcar.textContent = `Marcar ${sufixo}`;
                    desmarcar.textContent = `Desmarcar ${sufixo}`;
                    lista.replaceChildren(...visiveis.map((o) => {
                        const col = el('div', 'col-md-6');
                        const rotulo = el('label', 'form-check small mb-0');
                        const caixa = el('input', 'form-check-input');
                        caixa.type = 'checkbox';
                        caixa.checked = o.em_uso;
                        caixa.addEventListener('change', () => { caixa.disabled = true; definirObras(empresa, [o], caixa.checked); });
                        rotulo.append(caixa, el('span', 'form-check-label', `${o.codigo} · ${o.descricao}`), el('span', 'text-muted ms-1', `(${o.status})`));
                        if (!o.na_lista) rotulo.append(el('span', 'badge text-bg-warning ms-1', 'fora da lista do UAU'));
                        col.append(rotulo);
                        return col;
                    }));
                    if (visiveis.length === 0) lista.append(el('p', 'text-muted small mb-0', 'Nenhuma obra encontrada.'));
                };

                campo.addEventListener('input', () => { filtroObras = campo.value; desenharObras(); });
                topo.append(campo, marcar, desmarcar);
                td.append(topo, lista);
                tr.append(td);
                desenharObras();
                return tr;
            };

            const buscarObras = (codigo) => axios.get(url(codigo, '/obras')).then((r) => { obras = r.data.obras; });

            const abrirObras = (e) => {
                if (aberta === e.codigo) {
                    aberta = null;
                    desenhar();
                    return;
                }
                return buscarObras(e.codigo).then(() => { aberta = e.codigo; filtroObras = ''; desenhar(); }).catch(avisarErro);
            };

            const definirEmpresa = (e, emUso) => {
                if (!emUso && !confirm(`Deixar de usar ${e.razao_social}? As obras dela também saem de uso.`)) return;
                return axios.post(url(e.codigo), { em_uso: emUso })
                    .then((r) => {
                        showNotify('Empresas', r.data.message, 'success');
                        aberta = null;
                        return carregar().then(() => { if (emUso) return abrirObras(e); });
                    })
                    .catch(avisarErro);
            };

            const definirObras = (empresa, escolhidas, emUso) => {
                if (escolhidas.length === 0) return;
                return axios.post(url(empresa.codigo, '/obras'), { codigos: escolhidas.map((o) => o.codigo), em_uso: emUso })
                    .then((r) => { if (!r.data.success) showNotify('Atenção', r.data.message, 'error'); })
                    .catch(avisarErro)
                    .then(() => buscarObras(empresa.codigo))
                    .then(carregar)
                    .catch(avisarErro);
            };

            const mostrarFalha = (mensagem) => {
                falha.textContent = mensagem ?? '';
                falha.classList.toggle('d-none', !mensagem);
            };

            const carregar = () => axios.get(raiz.dataset.lista).then((r) => {
                empresas = r.data.empresas;
                document.getElementById('escolha-carregado').textContent = r.data.carregado_em ? `Lista do UAU de ${r.data.carregado_em}` : '';
                const consultando = r.data.situacao === 'consultando';
                andamento.classList.toggle('d-none', !consultando);
                botaoAtualizar.disabled = consultando;
                mostrarFalha(r.data.situacao === 'falha' ? r.data.mensagem : null);
                desenhar();
                return r.data.situacao;
            });

            let espera = null;
            const acompanhar = () => {
                clearTimeout(espera);
                return carregar().then((situacao) => {
                    if (situacao === 'consultando') espera = setTimeout(acompanhar, 2000);
                    if (situacao === 'vazio') mostrarFalha('O UAU está demorando para responder. Clique em "Atualizar lista" para tentar de novo.');
                }).catch(avisarErro);
            };
            const atualizar = () => axios.post(raiz.dataset.atualizar).then(acompanhar).catch(avisarErro);

            busca.addEventListener('input', desenhar);
            soEmUso.addEventListener('change', desenhar);
            botaoAtualizar.addEventListener('click', atualizar);
            carregar().then((situacao) => {
                if (situacao === 'vazio') return atualizar();
                if (situacao === 'consultando') return acompanhar();
            }).catch(avisarErro);
        })();
    </script>
@endpush
