@extends('adm.layout')
@section('heading','Detalhe da auditoria')
@section('description',__('audit.'.$event->action))
@section('actions')<a href="{{ route('adm.audit.index') }}" class="btn btn-outline-secondary">Voltar à auditoria</a>@endsection
@section('adm-content')
<section class="workspace-card"><dl class="row mb-0"><dt class="col-sm-3">Data</dt><dd class="col-sm-9">{{ \Illuminate\Support\Carbon::parse($event->created_at,'UTC')->timezone('Africa/Maputo')->format('d/m/Y H:i:s') }}</dd><dt class="col-sm-3">Responsável</dt><dd class="col-sm-9">{{ $actor??'Manutenção local' }}</dd><dt class="col-sm-3">Registo</dt><dd class="col-sm-9">{{ ['user'=>'Utilizador','halls'=>'Salão','tables'=>'Mesa','devices'=>'Dispositivo','establishment'=>'Estabelecimento','category'=>'Categoria','product'=>'Produto','receiving_account'=>'Conta recebedora','cash_session'=>'Sessão de caixa','pos_order'=>'Pedido de balcão','sale'=>'Venda interna'][$event->target_type]??'Sem alvo específico' }} {{ $event->target_id }}</dd></dl>
@foreach($context as $key=>$value)
<div class="border-top pt-3 mt-3"><h2 class="h6">{{ ['command_id'=>'Operação','terminal_id'=>'Terminal','reason'=>'Motivo','source'=>'Origem','before'=>'Antes','after'=>'Depois','roles_before'=>'Perfis anteriores','roles_after'=>'Perfis atuais','permissions_before'=>'Exceções anteriores','permissions_after'=>'Exceções atuais','active_before'=>'Estado anterior','active_after'=>'Estado atual'][$key]??$key }}</h2>
@if(is_array($value))
<dl class="audit-values">@forelse($value as $field=>$item)<dt>{{ config('permissions')[$field]??(\Illuminate\Support\Facades\Lang::has('fields.'.$field)?__('fields.'.$field):$field) }}</dt><dd>{{ is_array($item)?json_encode($item,JSON_UNESCAPED_UNICODE):($item===true?'Sim':($item===false?'Não':($item??'—'))) }}</dd>@empty<dd class="text-secondary">Sem valores</dd>@endforelse</dl>
@else<p class="mb-0 text-break">{{ is_bool($value)?($value?'Ativo':'Inativo'):$value }}</p>@endif</div>
@endforeach</section>
@endsection

