@extends('adm.layout')
@section('heading',$title)
@section('description','Este segredo é apresentado apenas nesta resposta.')
@section('adm-content')
<section class="panel pad">
    <p>{{ $help }}</p>
    <label for="secret" class="form-label fw-semibold">Segredo emitido</label>
    <textarea class="form-control font-monospace mb-3" id="secret" rows="3" readonly autocomplete="off" spellcheck="false">{{ $secret }}</textarea>
    <p class="text-secondary small">Entregue-o apenas ao destinatário autorizado. Não ficará disponível na lista nem na auditoria. Não atualize esta página para repetir a operação.</p>
    <a href="{{ $returnUrl }}" class="btn mainBtn">Já guardei, continuar</a>
</section>
@endsection

