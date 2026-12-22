@extends('adm.layout')
@section('heading','Detalhe da auditoria')
@section('description',__('audit.'.$event->action))
@section('actions')<a href="{{ route('adm.audit.index') }}" class="btn basic">Voltar à auditoria</a>@endsection
@section('adm-content')
@php
    $coded = ['type', 'state', 'kind', 'channel', 'fulfilment', 'status', 'copy_kind', 'document_type', 'match_type', 'match_state', 'refund_state', 'payment_terms', 'station'];
    $codes = __('audit_values') + __('audit_targets');
    $refused = str_ends_with($event->action, '.operation.denied');
    $sources = ($refused ? (__('audit_operations')[strstr($event->action, '.', true)] ?? []) : []) + ['password' => 'Palavra-passe', 'recovery' => 'Acesso temporário', 'cli' => 'Comando no servidor', 'local-console' => 'Comando no servidor', 'local-maintenance' => 'Manutenção no servidor', 'administrator' => 'Administrador'] + config('permissions');
@endphp
<section class="panel pad"><dl class="row mb-0"><dt class="col-sm-3">Data</dt><dd class="col-sm-9">{{ \Illuminate\Support\Carbon::parse($event->created_at,'UTC')->timezone('Africa/Maputo')->format('d/m/Y H:i:s') }}</dd><dt class="col-sm-3">Responsável</dt><dd class="col-sm-9">{{ $actor??'Manutenção local' }}</dd><dt class="col-sm-3">Registo</dt><dd class="col-sm-9">{{ __('audit_targets')[$event->target_type]??'Sem alvo específico' }} {{ $event->target_id }}</dd></dl>
@foreach($context as $key=>$value)
<div class="border-top pt-3 mt-3"><h2 class="h6">{{ ['command_id'=>'Operação','terminal_id'=>'Terminal','reason'=>'Motivo','source'=>$refused?'Operação pedida':'Origem','before'=>'Antes','after'=>'Depois','roles_before'=>'Perfis anteriores','roles_after'=>'Perfis atuais','permissions_before'=>'Exceções anteriores','permissions_after'=>'Exceções atuais','active_before'=>'Estado anterior','active_after'=>'Estado atual'][$key]??$key }}</h2>
@if(is_array($value))
<dl class="audit-values">@forelse($value as $field=>$item)<dt>{{ config('permissions')[$field]??(\Illuminate\Support\Facades\Lang::has('fields.'.$field)?__('fields.'.$field):$field) }}</dt><dd>{{ is_array($item)?($item===[]?'Nenhum':json_encode($item,JSON_UNESCAPED_UNICODE)):($item===true?'Sim':($item===false?'Não':(in_array($field,$coded,true)?($codes[(string)$item]??$item??'—'):($item??'—')))) }}</dd>@empty<dd class="text-secondary">Sem valores</dd>@endforelse</dl>
@else<p class="mb-0 text-break">{{ is_bool($value)?($value?'Ativo':'Inativo'):($key==='source'?($sources[(string)$value]??$value):($value??'—')) }}</p>@endif</div>
@endforeach</section>
@endsection

