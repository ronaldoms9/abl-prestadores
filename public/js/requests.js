function showNotify(title, message, type = 'success') {
    new Notify({
        status: type,
        title: title,
        text: message,
        effect: 'fade',
        speed: 300,
        showIcon: true,
        showCloseButton: true,
        autoclose: true,
        type: 1,
        position: 'right top'
    })
}

$(document).on('submit', '.axios-form', function (e) {
    // alert("AMIGO ESTOU AQUI");
    e.preventDefault();
    blockpage();
    try {
        let url = $(this).attr('action');
        let data = new FormData(this)
        if (!url)
            throw "URL não encontrada";


        axios.post(url, data)
            .then(res => {
                unblockpage();
                if (!res.data.success)
                    throw "Ocorreu um erro ao processar sua requisição";

                if ($('#dataTableBuilder').length) {
                    $('#dataTableBuilder').DataTable().ajax.reload();
                }
                // Telas com tabela comum (sem DataTables) pedem a recarga da página.
                recarregarSeNecessario();
                showNotify('Sucesso', res.data.message || "Seus dados foram atualizados com sucesso");

                $('.modal').modal('hide');
            }).catch((err, data) => {
            console.log('data', data)
            unblockpage();
            let message = err.response?.data?.message || "Ocorreu um erro ao tentar enviar os dados"; //typeof err.response?.data?.message === 'string' || err.response?.data?.message instanceof String ? err : (err.message && (typeof err.message === 'string' || err.message instanceof String) ? err.message : "Ocorreu um erro ao tentar enviar os dados")
            showNotify('Atenção', message || 'Ocorreu um erro, informa ao administrador', 'error');

        })

    } catch (e) {
        unblockpage();
        console.error('error', e);
        showNotify('Atenção', e.message || 'Ocorreu um erro, informa ao administrador', 'error');
    }
});


/** Páginas com tabela comum marcam um elemento com data-recarregar; depois de salvar ou excluir, a página recarrega. */
function recarregarSeNecessario() {
    if (document.querySelector('[data-recarregar]')) {
        setTimeout(function () { location.reload(); }, 700);
    }
}

function blockpage() {
//TODO: criar bloqueio de tela
}

function unblockpage() {
//TODO: criar desbloqueio de tela
}




/**
 * Liga o select2 nos <select class="select2"> do contexto. No modal, a lista abre
 * dentro dele: fora, o Bootstrap tira o foco do campo de busca. Vai no .modal-dialog
 * porque o .modal-content corta o que passa dele (overflow: hidden).
 */
function iniciarSelect2(contexto = document) {
    $(contexto).find('select.select2').not('.select2-hidden-accessible').each(function () {
        const modal = $(this).closest('.modal-dialog');
        $(this).select2({
            theme: 'bootstrap-5',
            language: 'pt-BR',
            width: '100%',
            dropdownParent: modal.length ? modal : $(document.body),
        });
        // Esc com a lista aberta fecha só a lista, não o modal. Sem seletor no .on(): a lista
        // já saiu da página quando o evento chega aqui, e o jQuery não a reconheceria.
        modal.off('keydown.select2-esc').on('keydown.select2-esc', (e) => {
            if (e.key === 'Escape' && e.target.classList.contains('select2-search__field')) e.stopPropagation();
        });
    });
}

$(() => iniciarSelect2());

/**
 * Deixa no select de obras só as da empresa escolhida (cada opção traz data-empresa).
 * A obra que já veio selecionada continua na lista até a empresa mudar.
 */
function filtrarObrasPorEmpresa(selectEmpresa, selectObra) {
    const vazia = selectObra.querySelector('option[value=""]');
    const obras = [...selectObra.querySelectorAll('option[data-empresa]')];

    const filtrar = (manter = '') => {
        const visiveis = obras.filter((o) => (selectEmpresa.value !== '' && o.dataset.empresa === selectEmpresa.value) || (manter !== '' && o.value === manter));
        selectObra.replaceChildren(vazia, ...visiveis);
        selectObra.value = manter;
        selectObra.disabled = selectEmpresa.value === '' && visiveis.length === 0;
        $(selectObra).trigger('change');
    };

    // O select2 avisa a mudança só pelo jQuery.
    $(selectEmpresa).on('change', () => filtrar());
    filtrar(selectObra.value);
}


function requestIntoModal(url) {

    blockpage();
    axios.get(url).then(view => {
        unblockpage();

        $('#modal-default').html(view.data);
        iniciarSelect2('#modal-default');
        $('#modal-default').modal('show');
    }).catch((erro) => {
        unblockpage();
        console.error('ERRO', erro)
        showNotify('Atenção', 'Ocorreu um erro ao carregar as informações', 'error');
    })

}


async function deleteDefault(url, data = {}, msg_alert = 'Deseja realmente excluir?', closeModal = true) {

    if (confirm(msg_alert)) {
        data._method = 'DELETE';
        return axios.post(url, data).then(res => {
            unblockpage();
            if (!res.data.success)
                throw "Ocorreu um erro ao processar sua requisição";

            if ($('#dataTableBuilder').length) {
                $('#dataTableBuilder').DataTable().ajax.reload();
            }
            recarregarSeNecessario();

            showNotify('Sucesso', res.data.message || "Seus dados foram excluidos com sucesso");

            if (closeModal)
                $('.modal').modal('hide');
            return true;
        }).catch((err, data) => {
            unblockpage();
            let message = err.response?.data?.message || "Ocorreu um erro ao tentar enviar os dados"; //typeof err.response?.data?.message === 'string' || err.response?.data?.message instanceof String ? err : (err.message && (typeof err.message === 'string' || err.message instanceof String) ? err.message : "Ocorreu um erro ao tentar enviar os dados")
            showNotify('Atenção', message, 'error');
            return false;
        })
    }
    return false;
}


/**
 * POST simples a uma ação que responde {success, message}: pergunta antes (se
 * houver pergunta), recarrega a tabela da tela e mostra a mensagem.
 */
async function postAction(url, pergunta = null, data = {}) {
    if (pergunta && !confirm(pergunta)) {
        return false;
    }

    blockpage();
    return axios.post(url, data).then(res => {
        unblockpage();
        if ($('#dataTableBuilder').length) {
            $('#dataTableBuilder').DataTable().ajax.reload(null, false);
        }
        showNotify('Sucesso', res.data.message || 'Pedido enviado.');
        return true;
    }).catch(err => {
        unblockpage();
        showNotify('Atenção', err.response?.data?.message || 'Ocorreu um erro ao enviar o pedido.', 'error');
        return false;
    });
}
