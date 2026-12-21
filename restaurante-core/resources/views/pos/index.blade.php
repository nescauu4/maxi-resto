@extends('pos.layout')
@section('heading', $terminal->name)
@section('pos-content')
@php($mine = $session && $session->operator_id === auth()->id())
<div class="row g-4">
<div class="col-lg-8">
<section class="pos-launch mb-4">
    <div class="pos-launch-info">
        <h2 class="pos-launch-title">Atendimento de balcão</h2>
        @if($mine)<p class="mb-0"><span class="pos-state {{ $session->state === 'open' ? 'pos-state-on' : '' }}">{{ $session->state === 'open' ? 'Caixa aberto' : 'Em contagem' }}</span> Sessão #{{ $session->id }}</p>
        @elseif($session)<p class="mb-0">Terminal ocupado por {{ $session->operator->name }}. O responsável deve fechar a sessão antes da troca.</p>
        @else<p class="mb-0">Abra o caixa para começar a atender.</p>@endif
    </div>
    @if($session?->state === 'open' && $mine)
        @can('orders.create')<form method="post" action="{{ route('pos.command','order') }}">@include('pos.key')<button class="pos-launch-button">@include('pos.icon', ['name' => 'plus'])Novo pedido</button></form>@endcan
    @else<a class="pos-launch-button" href="{{ route('pos.cash') }}">@include('pos.icon', ['name' => 'cash'])Ver caixa</a>@endif
</section>
<h2 class="h5">Pedidos em rascunho</h2>
<div class="pos-drafts mb-4">@forelse($orders as $order)<a class="pos-draft" href="{{ route('pos.orders.show',$order) }}"><strong>Pedido #{{ $order->id }}</strong><span>{{ $order->lines_count }} {{ $order->lines_count === 1 ? 'linha' : 'linhas' }} · Retomar pedido</span></a>@empty<p class="text-secondary">Sem pedidos por confirmar nesta sessão.</p>@endforelse</div>
<h2 class="h5">Últimas vendas internas</h2>
<div class="list-panel bg-white"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Venda</th><th>Total</th><th>Saldo</th><th>Estado</th></tr></thead><tbody>
@forelse($sales as $sale)<tr><td><a href="{{ route('pos.sales.show',$sale) }}">#{{ $sale->id }}</a></td><td>{{ \App\Support\Money::display($sale->netTotal()) }}</td><td>{{ \App\Support\Money::display($sale->balance()) }}@if($sale->credit() > 0)<small class="d-block">A devolver: {{ \App\Support\Money::display($sale->credit()) }}</small>@endif</td><td><span class="status-pill {{ $sale->credit() === 0 && $sale->balance() === 0 ? 'status-active' : '' }}">{{ $sale->credit() > 0 ? 'Crédito a devolver' : ($sale->balance() === 0 ? 'Liquidada' : 'Por liquidar') }}</span></td></tr>@empty<tr><td colspan="4" class="text-secondary">Ainda não há vendas.</td></tr>@endforelse
</tbody></table></div></div>
</div>
<aside class="col-lg-4"><section class="workspace-card"><h2 class="h5">Terminal {{ $terminal->code }}</h2><p class="small text-secondary">A operação usa o servidor local. Se a ligação falhar, confirme o estado no servidor antes de repetir um pagamento.</p>
<form method="post" action="{{ route('pos.unbind') }}">@csrf @method('delete')<button class="btn btn-outline-secondary btn-sm">Desvincular deste navegador</button></form>
<hr><h2 class="h6">Últimos fechos</h2>@forelse($closures as $closed)<a class="d-block py-2" href="{{ route('pos.closures.show',$closed) }}">Sessão #{{ $closed->id }} · {{ $closed->closed_at->timezone('Africa/Maputo')->format('d/m H:i') }}</a>@empty<p class="small text-secondary">Nenhum fecho registado.</p>@endforelse</section></aside>
</div>
@endsection
