@extends('pos.layout')
@section('heading','Caixa · '.$terminal->code)
@section('pos-content')
@if(!$session)
<section class="workspace-card" style="max-width:760px"><h2 class="h5">Abrir sessão</h2><p>Operador: <strong>{{ auth()->user()->name }}</strong> · Terminal: <strong>{{ $terminal->code }}</strong></p>
@can('cash.open.request')<form method="post" action="{{ route('pos.command','open') }}">@include('pos.key')
<label class="form-label" for="opening">Fundo inicial em MZN</label><input class="form-control" type="text" inputmode="decimal" id="opening" name="opening" placeholder="0.00" required>
@include('pos.approval',['prefix'=>'open'])<button class="btn btn-dark mt-3">Autorizar e abrir caixa</button></form>@else<p>O seu acesso não permite abrir sessões.</p>@endcan</section>
@elseif($session->state === 'open')
<div class="row g-4"><div class="col-lg-7"><section class="workspace-card"><h2 class="h5">Sangria ou suprimento</h2><p class="text-secondary">Sessão #{{ $session->id }} · aberta por {{ auth()->user()->name }}</p>
<form method="post" action="{{ route('pos.command','move') }}">@include('pos.key',['version'=>$session->version,'sessionId'=>$session->id])
<div class="row g-3"><div class="col-sm-6"><label class="form-label" for="kind">Movimento</label><select class="form-select" name="kind" id="kind"><option value="supply">Suprimento · entrada</option><option value="withdrawal">Sangria · saída</option></select></div><div class="col-sm-6"><label class="form-label" for="amount">Montante em MZN</label><input class="form-control" type="text" inputmode="decimal" name="amount" id="amount" required></div></div>
@include('pos.approval',['prefix'=>'move'])<button class="btn btn-dark mt-3">Autorizar movimento</button></form>
</section></div><div class="col-lg-5"><section class="workspace-card"><h2 class="h5">Preparar o fecho</h2><p>A contagem bloqueia novos movimentos em dinheiro nesta sessão. Conte o dinheiro físico antes de consultar o valor esperado.</p>
<form method="post" action="{{ route('pos.command','count') }}">@include('pos.key',['version'=>$session->version,'sessionId'=>$session->id])<button class="btn btn-outline-dark">Iniciar contagem</button></form></section>
@include('pos.cash-transfers')</div></div>
@elseif($session->counted_cents === null)
<section class="workspace-card" style="max-width:680px"><h2 class="h5">Contagem cega · sessão #{{ $session->id }}</h2><p class="text-secondary">Conte o dinheiro físico. O valor esperado será mostrado depois de submeter.</p>
<form method="post" action="{{ route('pos.command','submit-count') }}">@include('pos.key',['version'=>$session->version,'sessionId'=>$session->id])
<label class="form-label" for="counted">Total contado em MZN</label><input class="form-control" inputmode="decimal" id="counted" name="counted" required>
<button class="btn btn-dark mt-3">Submeter contagem</button></form></section>
@else
<section class="workspace-card"><h2 class="h5">Conferência do gerente · sessão #{{ $session->id }}</h2>
<div class="row g-3 my-2"><div class="col-sm-4">Contado<strong class="d-block">{{ \App\Support\Money::display($session->counted_cents) }}</strong></div><div class="col-sm-4">Esperado<strong class="d-block">{{ \App\Support\Money::display($session->expected_cents) }}</strong></div><div class="col-sm-4">Diferença<strong class="d-block">{{ \App\Support\Money::display($session->difference_cents) }}</strong></div></div>
<h3 class="h6 mt-4">Digitais pendentes ou em divergência</h3>@forelse($pending as $payment)<p class="small mb-1"><a href="{{ route('pos.sales.show',$payment->sale_id) }}">Venda #{{ $payment->sale_id }}</a> · {{ \App\Support\Money::display($payment->amount_cents) }} · {{ __('pos.'.$payment->state) }}</p>@empty @if($deposits->isEmpty())<p class="text-secondary small">Sem pendências.</p>@endif @endforelse
@foreach($deposits as $deposit)<p class="small mb-1"><a href="{{ route('pos.b2b.show',$deposit->b2b_order_id) }}">Sinal B2B ENC-{{ $deposit->b2b_order_id }}</a> · {{ __('pos.'.$deposit->method) }} · {{ \App\Support\Money::display($deposit->amount_cents) }} · por confirmar</p>@endforeach
<form method="post" action="{{ route('pos.command','close') }}">@include('pos.key',['version'=>$session->version,'sessionId'=>$session->id])
@foreach($refunds as $refund)<p class="small mt-2">Reembolso #{{ $refund->id }} pendente · {{ \App\Support\Money::display($refund->amount_cents) }} · <a href="{{ route('pos.sales.show',$refund->sale_id) }}">Venda #{{ $refund->sale_id }}</a></p>@endforeach
@if($pending->isNotEmpty() || $refunds->isNotEmpty() || $deposits->isNotEmpty())<label class="form-check mt-3"><input class="form-check-input" type="checkbox" name="accept_pending" value="1" required><span class="form-check-label">O gerente aceita estas pendências e reembolsos para reconciliação posterior.</span></label>@endif
@include('pos.approval',['prefix'=>'close'])<button class="btn btn-dark mt-3">Autorizar fecho definitivo</button></form>
<details class="mt-4"><summary>Rejeitar esta contagem e contar novamente</summary><form method="post" action="{{ route('pos.command','recount') }}">@include('pos.key',['version'=>$session->version,'sessionId'=>$session->id])@include('pos.approval',['prefix'=>'recount'])<button class="btn btn-outline-dark mt-3">Autorizar recontagem</button></form></details>
</section>
@endif
@endsection

