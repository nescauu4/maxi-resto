@extends('pos.layout')
@section('heading', 'Balcão')
@section('ds', true)
@php($mine = $session && $session->operator_id === auth()->id())
@section('subheading', $terminal->name.' · Terminal '.$terminal->code)
@section('page-actions')
    @if($session)<span class="badge {{ $session->state === 'open' ? 'badge-green' : 'badge-amber' }}">{{ $session->state === 'open' ? 'Caixa aberto' : 'Em contagem' }}</span>@else<span class="badge">Caixa fechado</span>@endif
    <a class="btn btn-secondary" href="{{ route('pos.cash') }}">@include('ui.icon', ['name' => 'cash'])Ver caixa</a>
@endsection
@section('pos-content')
<div class="hero-sale">
    <div>
        <h2>Venda de balcão</h2>
        @if($mine)<p>{{ $terminal->name }} · {{ auth()->user()->name }} · Sessão #{{ $session->id }}</p>
        @elseif($session)<p>Terminal ocupado por {{ $session->operator->name }}. O responsável deve fechar a sessão antes da troca.</p>
        @else<p>Abra o caixa para começar a atender.</p>@endif
    </div>
    @if($session?->state === 'open' && $mine)
        @can('orders.create')<form method="post" action="{{ route('pos.command','order') }}">@include('pos.key')<button class="btn btn-primary">@include('ui.icon', ['name' => 'plus'])Novo pedido</button></form>@endcan
    @else<a class="btn btn-primary" href="{{ route('pos.cash') }}">@include('ui.icon', ['name' => 'cash'])Abrir caixa</a>@endif
</div>
<div class="balcony-grid mt-4">
    <div class="stack">
        <section class="card">
            <header class="card-head"><h2>Pedidos em rascunho</h2><span class="badge">{{ $orders->count() }} {{ $orders->count() === 1 ? 'rascunho' : 'rascunhos' }}</span></header>
            <div class="card-body"><div class="stack-sm">
                @forelse($orders as $order)
                <article class="draft-card">
                    <span class="icon-chip">@include('ui.icon', ['name' => 'draft'])</span>
                    <div class="grow"><h3>Pedido #{{ $order->id }}</h3><span class="muted small">{{ $order->lines_count }} {{ $order->lines_count === 1 ? 'linha' : 'linhas' }} · {{ $order->created_at?->timezone('Africa/Maputo')->format('H:i') }}</span></div>
                    <span class="badge">Rascunho</span><a class="btn btn-secondary" href="{{ route('pos.orders.show',$order) }}">Retomar</a>
                </article>
                @empty
                <div class="empty">@include('ui.icon', ['name' => 'draft'])<strong>Sem rascunhos</strong><p>Sem pedidos por confirmar nesta sessão.</p></div>
                @endforelse
            </div></div>
        </section>
        <section class="card">
            <header class="card-head"><h2>Últimas vendas</h2><a class="btn btn-text" href="{{ route('pos.cash') }}">Ver caixa</a></header>
            <div class="card-body"><div class="table-wrap"><table class="table align-middle">
                <thead><tr><th scope="col">Venda</th><th scope="col">Total</th><th scope="col">Saldo</th><th scope="col">Estado</th><th scope="col"><span class="sr-only">Ações</span></th></tr></thead>
                <tbody>
                @forelse($sales as $sale)
                <tr><td>#{{ $sale->id }}</td><td>{{ \App\Support\Money::display($sale->netTotal()) }}</td><td>{{ \App\Support\Money::display($sale->balance()) }}@if($sale->credit() > 0)<small class="d-block">A devolver: {{ \App\Support\Money::display($sale->credit()) }}</small>@endif</td>
                    <td>@if($sale->credit() > 0)<span class="badge badge-purple">Crédito a devolver</span>@elseif($sale->balance() === 0)<span class="badge badge-green">Liquidada</span>@else<span class="badge badge-amber">Por liquidar</span>@endif</td>
                    <td><a class="btn btn-text" href="{{ route('pos.sales.show',$sale) }}">Abrir</a></td></tr>
                @empty
                <tr><td colspan="5" class="muted">Ainda não há vendas.</td></tr>
                @endforelse
                </tbody></table></div></div>
        </section>
    </div>
    <div class="stack">
        <section class="card">
            <header class="card-head"><h2>Terminal</h2></header>
            <div class="card-body">
                <div class="summary-line"><span>Dispositivo</span><strong>{{ $terminal->name }} ({{ $terminal->code }})</strong></div>
                <div class="summary-line"><span>Operador</span><strong>{{ $session?->operator?->name ?? '—' }}</strong></div>
                <div class="summary-line"><span>Sessão</span><strong>{{ $session ? '#'.$session->id : '—' }}</strong></div>
                <div class="summary-line"><span>Estado</span><strong>@if($session)<span class="badge {{ $session->state === 'open' ? 'badge-green' : 'badge-amber' }}">{{ $session->state === 'open' ? 'Aberto' : 'Em contagem' }}</span>@else<span class="badge">Fechado</span>@endif</strong></div>
                <p class="small muted mt-2">A operação usa o servidor local. Se a ligação falhar, confirme o estado no servidor antes de repetir um pagamento.</p>
            </div>
            <div class="card-foot"><form method="post" action="{{ route('pos.unbind') }}">@csrf @method('delete')<button class="btn btn-secondary btn-sm">Desvincular deste navegador</button></form></div>
        </section>
        <section class="card">
            <header class="card-head"><h2>Últimos fechos</h2></header>
            <div class="card-body"><div class="table-wrap"><table class="table align-middle">
                <thead><tr><th scope="col">Sessão</th><th scope="col">Data/hora</th><th scope="col">Estado</th></tr></thead>
                <tbody>
                @forelse($closures as $closed)
                <tr><td><a href="{{ route('pos.closures.show',$closed) }}">#{{ $closed->id }}</a></td><td>{{ $closed->closed_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }}</td><td><span class="badge badge-green">Fechado</span></td></tr>
                @empty
                <tr><td colspan="3" class="muted">Nenhum fecho registado.</td></tr>
                @endforelse
                </tbody></table></div></div>
        </section>
    </div>
</div>
@endsection
