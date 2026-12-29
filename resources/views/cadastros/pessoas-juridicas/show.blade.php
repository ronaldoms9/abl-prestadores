@extends('layouts.modal', [
    'size' => 'modal-wide',
    'title' => $pessoa->razao_social,
])

@section('footer')
    <span></span>
    <button type="button" data-bs-dismiss="modal" class="btn btn-link"><i class="fa fa-times"></i> Fechar</button>
@endsection

@section('content')
    <dl class="row mb-3">
        <dt class="col-sm-3">CNPJ</dt>
        <dd class="col-sm-9">{{ $pessoa->cnpj_formatado }}</dd>

        <dt class="col-sm-3">Situação</dt>
        <dd class="col-sm-9">@include('cadastros._situacao', ['ativo' => $pessoa->ativo])</dd>

        <dt class="col-sm-3">Responsável</dt>
        <dd class="col-sm-9">
            @if ($pessoa->responsavelAtual)
                {{ $pessoa->responsavelAtual->pessoaFisica->nome }}
                ({{ $pessoa->responsavelAtual->pessoaFisica->cpf_formatado }})
                · desde {{ $pessoa->responsavelAtual->inicio->format('d/m/Y') }}
            @else
                —
            @endif
        </dd>

        <dt class="col-sm-3">Nome fantasia</dt>
        <dd class="col-sm-9">{{ $pessoa->nome_fantasia ?? '—' }}</dd>

        <dt class="col-sm-3">Inscrições</dt>
        <dd class="col-sm-9">
            Estadual: {{ $pessoa->inscricao_estadual ?? '—' }} · Municipal: {{ $pessoa->inscricao_municipal ?? '—' }}
        </dd>

        <dt class="col-sm-3">Regime tributário</dt>
        <dd class="col-sm-9">{{ $pessoa->regime_tributario ?? '—' }}</dd>

        <dt class="col-sm-3">E-mail</dt>
        <dd class="col-sm-9">{{ $pessoa->email ?? '—' }}</dd>

        <dt class="col-sm-3">Telefone</dt>
        <dd class="col-sm-9">{{ $pessoa->telefone ?? '—' }}</dd>

        <dt class="col-sm-3">Endereço</dt>
        <dd class="col-sm-9">{{ $pessoa->endereco?->formatado() ?: '—' }}</dd>

        @include('cadastros._rodape-uau', ['registro' => $pessoa])
    </dl>

    @include('cadastros._envio-uau', ['registro' => $pessoa, 'recarregarUrl' => route('pessoa-juridica.show', $pessoa->id)])

    <h6 class="text-semibold">Pessoas físicas sugeridas</h6>
    @include('cadastros._vinculos', [
        'pessoas' => $pessoa->pessoasFisicasSugeridas,
        'documento' => fn ($pf) => $pf->cpf_formatado,
        'nome' => fn ($pf) => $pf->nome,
    ])

    <h6 class="text-semibold mt-3">Dados bancários</h6>
    @include('cadastros._bancos')

    <h6 class="text-semibold mt-3">Chaves PIX</h6>
    @include('cadastros._chaves-pix')

    @permission('documento-list')
        @include('cadastros._documentos', [
            'donoApelido' => 'pessoa-juridica',
            'donoId' => $pessoa->id,
            'documentos' => $pessoa->documentos,
            'recarregarUrl' => route('pessoa-juridica.show', $pessoa->id),
        ])
    @endpermission

    <h6 class="text-semibold mt-3">Histórico</h6>
    @include('cadastros._historico')
@endsection
