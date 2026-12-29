@extends('layouts.modal', [
    'size' => 'modal-wide',
    'title' => $pessoa->nome,
])

@section('footer')
    <span></span>
    <button type="button" data-bs-dismiss="modal" class="btn btn-link"><i class="fa fa-times"></i> Fechar</button>
@endsection

@section('content')
    <dl class="row mb-3">
        <dt class="col-sm-3">CPF</dt>
        <dd class="col-sm-9">{{ $pessoa->cpf_formatado }}</dd>

        <dt class="col-sm-3">Situação</dt>
        <dd class="col-sm-9">@include('cadastros._situacao', ['ativo' => $pessoa->ativo])</dd>

        <dt class="col-sm-3">Nascimento</dt>
        <dd class="col-sm-9">{{ $pessoa->nascimento?->format('d/m/Y') ?? '—' }}</dd>

        <dt class="col-sm-3">E-mail</dt>
        <dd class="col-sm-9">{{ $pessoa->email ?? '—' }}</dd>

        <dt class="col-sm-3">Telefone</dt>
        <dd class="col-sm-9">{{ $pessoa->telefone ?? '—' }}</dd>

        <dt class="col-sm-3">Endereço</dt>
        <dd class="col-sm-9">{{ $pessoa->endereco?->formatado() ?: '—' }}</dd>

        @include('cadastros._rodape-uau', ['registro' => $pessoa])
    </dl>

    @include('cadastros._envio-uau', ['registro' => $pessoa, 'recarregarUrl' => route('pessoa-fisica.show', $pessoa->id)])

    <h6 class="text-semibold">Pessoa jurídica vinculada</h6>
    @include('cadastros._vinculos', [
        'vinculos' => $pessoa->pessoasJuridicasVinculadas(),
        'vazio' => 'Nenhuma pessoa jurídica vinculada.',
        'documento' => fn ($pj) => $pj->cnpj_formatado,
        'nome' => fn ($pj) => $pj->razao_social,
    ])

    <h6 class="text-semibold mt-3">Dados bancários</h6>
    @include('cadastros._bancos')

    <h6 class="text-semibold mt-3">Chaves PIX</h6>
    @include('cadastros._chaves-pix')

    @permission('documento-list')
        @include('cadastros._documentos', [
            'donoApelido' => 'pessoa-fisica',
            'donoId' => $pessoa->id,
            'documentos' => $pessoa->documentos,
            'recarregarUrl' => route('pessoa-fisica.show', $pessoa->id),
        ])
    @endpermission

    <h6 class="text-semibold mt-3">Histórico</h6>
    @include('cadastros._historico')
@endsection
