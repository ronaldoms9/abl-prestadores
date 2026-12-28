{{--
    Aviso no formulário de uma PF ou PJ que veio do UAU (E1 fatia 7f): diz quando
    a alteração chega ao UAU. Pessoa pendente não é sobrescrita pela sincronização
    (D4.8), então nada do que se altera aqui é desfeito. Recebe $pessoa.
--}}
@if ($pessoa->uau_codigo)
    <div class="alert alert-warning small">
        Esta pessoa vem do UAU (código {{ $pessoa->uau_codigo }}).
        @if (\App\Actions\Uau\EnviarPessoa::habilitada())
            As alterações feitas aqui são gravadas no UAU na próxima sincronização (todo dia às {{ config('uau.sincronizacao.horario') }}, ou em "Sincronizar agora").
        @else
            Enquanto a gravação no UAU não estiver ligada, as alterações feitas aqui ficam só neste sistema: o UAU continua com o dado antigo,
            e a pessoa fica como "Envio ao UAU pendente". A sincronização diária não desfaz o que foi alterado.
        @endif
    </div>
@endif
