<dt class="col-sm-3">Código no UAU</dt>
<dd class="col-sm-9">{{ $registro->uau_codigo ?? '—' }}</dd>

<dt class="col-sm-3">Sincronizado em</dt>
<dd class="col-sm-9">{{ $registro->sincronizado_em?->format('d/m/Y H:i') ?? '—' }}</dd>

@if ($registro instanceof \App\Models\PessoaFisica || $registro instanceof \App\Models\PessoaJuridica)
    <dt class="col-sm-3">Envio ao UAU</dt>
    <dd class="col-sm-9">
        @if ($registro->uau_envio)
            <span class="badge text-bg-{{ $registro->uau_envio->cor() }}">{{ $registro->uau_envio->rotulo() }}</span>
            @if ($registro->uau_envio === \App\Enums\EnvioUau::Pendente)
                <small class="text-muted d-block">{{ \App\Actions\Uau\EnviarPessoa::habilitada()
                    ? 'Vai ao UAU na próxima sincronização (todo dia às '.config('uau.sincronizacao.horario').', ou em "Sincronizar agora").'
                    : 'A gravação no UAU ainda não foi ligada. A pessoa será enviada quando for.' }}</small>
            @endif
            @if ($registro->uau_envio === \App\Enums\EnvioUau::Erro && $registro->uau_envio_erro)
                <small class="text-danger d-block">{{ $registro->uau_envio_erro }}</small>
            @endif
        @else
            —
        @endif
    </dd>
@endif
