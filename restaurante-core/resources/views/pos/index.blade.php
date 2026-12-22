@extends('pos.layout')
@section('heading', 'Balcão')
@php($mine = $session && $session->operator_id === auth()->id())
@section('subheading', $terminal->name.' · Terminal '.$terminal->code)
@section('page-actions')
    @if($session)<span class="flag {{ $session->state === 'open' ? 'good' : 'wait' }}">{{ $session->state === 'open' ? 'Sessão aberta' : 'Em contagem' }}</span>@else<span class="flag grey">Caixa fechado</span>@endif
    @if($session?->state === 'open' && $mine)
        @can('orders.create')<form method="post" action="{{ route('pos.command','order') }}">@include('pos.key')<button class="btn mainBtn">@include('ui.icon', ['name' => 'Plus'])Novo pedido</button></form>@endcan
    @else<a class="btn mainBtn" href="{{ route('pos.cash') }}">@include('ui.icon', ['name' => 'Wallet'])Abrir caixa</a>@endif
@endsection
@section('pos-content')
@if($session && ! $mine)<div class="notice wait" role="status">@include('ui.icon', ['name' => 'CircleAlert'])<div>Terminal ocupado por {{ $session->operator->name }}. O responsável deve fechar a sessão antes da troca.</div></div>@endif
<div class="payLayout">
<div class="column">
    <section class="panel">
        <div class="panelTop"><h2>Pedidos em rascunho</h2><span class="counter">{{ $orders->count() }}</span></div>
        @if($orders->isEmpty())<section class="noContent">@include('ui.icon', ['name' => 'ClipboardList', 'size' => 44])<h3>Sem rascunhos</h3><p>{{ $session ? 'Sem pedidos por confirmar nesta sessão.' : 'Abra o caixa para começar a atender.' }}</p></section>
        @else<div class="configRows">@foreach($orders as $order)<a href="{{ route('pos.orders.show',$order) }}">@include('ui.icon', ['name' => 'ClipboardList'])<span>Pedido #{{ $order->id }}<small>{{ $order->lines_count }} {{ $order->lines_count === 1 ? 'linha' : 'linhas' }} · {{ $order->created_at?->timezone('Africa/Maputo')->format('H:i') }}</small></span><span class="next">Retomar @include('ui.icon', ['name' => 'ArrowRight'])</span></a>@endforeach</div>@endif
    </section>
    <section class="panel">
        <div class="panelTop"><h2>Terminal</h2>@rehearsal<span class="flag wait">Modo ensaio</span>@endrehearsal</div>
        <div class="detailList">
            <div class="keyline"><span>Dispositivo</span><strong>{{ $terminal->name }} ({{ $terminal->code }})</strong></div>
            <div class="keyline"><span>Operador</span><strong>{{ $session?->operator?->name ?? '—' }}</strong></div>
            <div class="keyline"><span>Sessão</span><strong>{{ $session ? '#'.$session->id : '—' }}</strong></div>
        </div>
        <div class="pad"><form method="post" action="{{ route('pos.unbind') }}">@csrf @method('delete')<button class="btn basic">Desvincular deste navegador</button></form><p class="none">A operação usa o servidor local. Se a ligação falhar, confirme o estado no servidor antes de repetir um pagamento.</p></div>
    </section>
</div>
<div class="column">
    <section class="panel">
        <div class="panelTop"><h2>Últimas vendas</h2><a class="next" href="{{ route('pos.cash') }}">@include('ui.icon', ['name' => 'ArrowRight'])<span>Ver caixa</span></a></div>
        <div class="tableBox"><table class="table gridTable">
            <thead><tr><th scope="col">Venda</th><th scope="col">Hora</th><th scope="col">Total</th><th scope="col">Saldo</th><th scope="col">Estado</th></tr></thead>
            <tbody>
            @forelse($sales as $sale)
            <tr><td><a href="{{ route('pos.sales.show',$sale) }}">#{{ $sale->id }}</a></td><td>{{ $sale->confirmed_at?->timezone('Africa/Maputo')->format('H:i') }}</td><td><strong>{{ \App\Support\Money::display($sale->netTotal()) }}</strong></td><td>{{ \App\Support\Money::display($sale->balance()) }}@if($sale->credit() > 0)<small class="d-block">A devolver: {{ \App\Support\Money::display($sale->credit()) }}</small>@endif</td>
                <td>@if($sale->credit() > 0)<span class="flag blue">Crédito a devolver</span>@elseif($sale->balance() === 0)<span class="flag good">Liquidada</span>@else<span class="flag wait">Por liquidar</span>@endif</td></tr>
            @empty
            <tr><td colspan="5" class="text-center text-secondary py-5">Ainda não há vendas.</td></tr>
            @endforelse
            </tbody></table></div>
    </section>
    <section class="panel">
        <div class="panelTop"><h2>Últimos fechos</h2></div>
        <div class="tableBox"><table class="table gridTable">
            <thead><tr><th scope="col">Sessão</th><th scope="col">Data/hora</th><th scope="col">Estado</th></tr></thead>
            <tbody>
            @forelse($closures as $closed)
            <tr><td><a href="{{ route('pos.closures.show',$closed) }}">#{{ $closed->id }}</a></td><td>{{ $closed->closed_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }}</td><td><span class="flag good">Fechado</span></td></tr>
            @empty
            <tr><td colspan="3" class="text-center text-secondary py-5">Nenhum fecho registado.</td></tr>
            @endforelse
            </tbody></table></div>
    </section>
</div>
</div>
@endsection
