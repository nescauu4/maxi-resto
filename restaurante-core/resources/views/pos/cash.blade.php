@extends('pos.layout')
@section('heading', 'Caixa')
@section('ds', true)
@section('subheading', 'Terminal '.$terminal->code.' · '.auth()->user()->name.' · '.now('Africa/Maputo')->format('d/m/Y H:i'))
@section('page-actions')
    @if(!$session)<span class="badge">Fechada</span>
    @elseif($session->state === 'open')<span class="badge badge-green">Aberta</span>
    @else<span class="badge badge-amber">Em contagem</span>@endif
@endsection
@section('pos-content')
@if(!$session)
<div class="cash-layout">
<section class="card">
    <header class="card-head"><h2>Abrir sessão</h2></header>
    <div class="card-body">
        <p class="mb-3">Operador: <strong>{{ auth()->user()->name }}</strong> · Terminal: <strong>{{ $terminal->code }}</strong></p>
        @can('cash.open.request')
        <form class="stack" method="post" action="{{ route('pos.command','open') }}">@include('pos.key')
            <div class="field"><label for="opening">Fundo inicial</label><span class="money-input"><input class="form-control" type="text" inputmode="decimal" id="opening" name="opening" placeholder="0,00" required><span>MZN</span></span></div>
            @include('pos.approval',['prefix'=>'open'])
            <button class="btn btn-primary">Autorizar e abrir caixa</button>
        </form>
        @else
        <div class="alert alert-warn">@include('ui.icon', ['name' => 'warn'])<div>O seu acesso não permite abrir sessões.</div></div>
        @endcan
    </div>
</section>
</div>
@elseif($session->state === 'open')
@php($incoming = $transfers->filter(fn ($transfer) => $transfer->target_session_id === $session->id && $transfer->state === 'pending')->count())
<div class="grid grid-4">
    <div class="card metric"><span>Sessão atual</span><strong>#{{ $session->id }}</strong><span class="small muted">Aberta às {{ $session->opened_at->timezone('Africa/Maputo')->format('H:i') }}</span></div>
    <div class="card metric"><span>Fundo inicial</span><strong>{{ \App\Support\Money::display($session->opening_cents) }}</strong><span class="small muted">Registado na abertura</span></div>
    <div class="card metric"><span>Operador</span><strong>{{ auth()->user()->name }}</strong><span class="small muted">Terminal {{ $terminal->code }}</span></div>
    <div class="card metric"><span>Transferências</span><strong>{{ $incoming }}</strong><span class="small muted">Por aceitar</span></div>
</div>
<div class="cash-layout mt-4">
    <div class="stack">
        <section class="card">
            <header class="card-head"><h2>Sangria ou suprimento</h2></header>
            <div class="card-body">
                <form class="stack" method="post" action="{{ route('pos.command','move') }}">@include('pos.key',['version'=>$session->version,'sessionId'=>$session->id])
                    <div class="grid grid-2">
                        <div class="field"><label for="kind">Tipo de movimento</label><select class="form-select" name="kind" id="kind"><option value="supply">Suprimento · entrada</option><option value="withdrawal">Sangria · saída</option></select></div>
                        <div class="field"><label for="amount">Montante</label><span class="money-input"><input class="form-control" type="text" inputmode="decimal" name="amount" id="amount" required><span>MZN</span></span></div>
                    </div>
                    @include('pos.approval',['prefix'=>'move'])
                    <button class="btn btn-primary">Autorizar movimento</button>
                </form>
            </div>
        </section>
        <section class="card">
            <header class="card-head"><h2>Fecho da sessão</h2></header>
            <div class="card-body stack">
                <div class="alert alert-info">@include('ui.icon', ['name' => 'info'])<div><strong>Preparar o fecho</strong> A contagem bloqueia novos movimentos em dinheiro nesta sessão. Conte o dinheiro físico antes de consultar o valor esperado.</div></div>
                <form method="post" action="{{ route('pos.command','count') }}">@include('pos.key',['version'=>$session->version,'sessionId'=>$session->id])<button class="btn btn-secondary">Iniciar contagem cega</button></form>
            </div>
        </section>
    </div>
    <div class="stack">@include('pos.cash-transfers')</div>
</div>
@elseif($session->counted_cents === null)
<div class="cash-layout">
<section class="card">
    <header class="card-head"><h2>Contagem cega · sessão #{{ $session->id }}</h2></header>
    <div class="card-body">
        <form class="blind-count" method="post" action="{{ route('pos.command','submit-count') }}">@include('pos.key',['version'=>$session->version,'sessionId'=>$session->id])
            <p>Conte o dinheiro físico. O valor esperado será mostrado depois de submeter.</p>
            <div class="field"><label for="counted">Total contado</label><span class="money-input"><input class="form-control" inputmode="decimal" id="counted" name="counted" required><span>MZN</span></span></div>
            <button class="btn btn-primary">Submeter contagem</button>
        </form>
    </div>
</section>
</div>
@else
<div class="cash-layout">
<section class="card">
    <header class="card-head"><h2>Conferência do gerente · sessão #{{ $session->id }}</h2></header>
    <div class="card-body stack">
        <div class="grid grid-3">
            <div class="card metric"><span>Contado</span><strong>{{ \App\Support\Money::display($session->counted_cents) }}</strong></div>
            <div class="card metric"><span>Esperado</span><strong>{{ \App\Support\Money::display($session->expected_cents) }}</strong></div>
            <div class="card metric"><span>Diferença</span><strong>{{ \App\Support\Money::display($session->difference_cents) }}</strong></div>
        </div>
        <div>
            <h3>Digitais pendentes ou em divergência</h3>
            @forelse($pending as $payment)<p class="small mb-1"><a href="{{ route('pos.sales.show',$payment->sale_id) }}">Venda #{{ $payment->sale_id }}</a> · {{ \App\Support\Money::display($payment->amount_cents) }} · {{ __('pos.'.$payment->state) }}</p>@empty @if($deposits->isEmpty())<p class="muted small">Sem pendências.</p>@endif @endforelse
            @foreach($deposits as $deposit)<p class="small mb-1"><a href="{{ route('pos.b2b.show',$deposit->b2b_order_id) }}">Sinal B2B ENC-{{ $deposit->b2b_order_id }}</a> · {{ __('pos.'.$deposit->method) }} · {{ \App\Support\Money::display($deposit->amount_cents) }} · por confirmar</p>@endforeach
        </div>
        <form class="stack" method="post" action="{{ route('pos.command','close') }}">@include('pos.key',['version'=>$session->version,'sessionId'=>$session->id])
            @foreach($refunds as $refund)<p class="small">Reembolso #{{ $refund->id }} pendente · {{ \App\Support\Money::display($refund->amount_cents) }} · <a href="{{ route('pos.sales.show',$refund->sale_id) }}">Venda #{{ $refund->sale_id }}</a></p>@endforeach
            @if($pending->isNotEmpty() || $refunds->isNotEmpty() || $deposits->isNotEmpty())<label class="form-check"><input class="form-check-input" type="checkbox" name="accept_pending" value="1" required><span class="form-check-label">O gerente aceita estas pendências e reembolsos para reconciliação posterior.</span></label>@endif
            @include('pos.approval',['prefix'=>'close'])
            <button class="btn btn-primary">Autorizar fecho definitivo</button>
        </form>
        <details><summary class="btn btn-secondary">Rejeitar esta contagem e contar novamente</summary><form class="stack mt-3" method="post" action="{{ route('pos.command','recount') }}">@include('pos.key',['version'=>$session->version,'sessionId'=>$session->id])@include('pos.approval',['prefix'=>'recount'])<button class="btn btn-secondary">Autorizar recontagem</button></form></details>
    </div>
</section>
</div>
@endif
@endsection
