{{-- Formulário novo aberto pela busca no UAU (E2 fatia 4a): diz por que a pessoa não veio do UAU. --}}
@if ($motivo === 'nao_encontrada')
    <div class="alert alert-info small">
        O documento não foi encontrado no sistema nem no UAU. A pessoa será cadastrada só neste sistema até a gravação no UAU ser ligada.
    </div>
@elseif ($motivo === 'falha')
    <div class="alert alert-warning small">
        Não foi possível consultar o UAU. Confira no UAU se a pessoa já existe antes de salvar, para não duplicar o cadastro.
    </div>
@endif
