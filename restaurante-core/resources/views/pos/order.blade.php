@extends('pos.layout')
@section('heading','Pedido #'.$order->id)
@section('pos-fill', true)
@section('pos-content')
@php
    $subtotal = (int) $order->lines->sum('total_cents');
    $net = $subtotal - $order->discount_cents;
    // A tap on a product already in the ticket (without a note) adds to that line instead of opening another.
    $mergeable = $order->lines->filter(fn ($line) => blank($line->note))->keyBy('product_id');
    $sellable = $products->filter(fn ($product) => $prices[$product->id] ?? null);
    $lines = $order->lines->count();
@endphp
<main class="sale" id="conteudo">
<section class="counterPane" aria-label="Produtos">
    <div class="tillHead"><h1>Adicionar produtos</h1><span>Balcão · Pedido #{{ $order->id }}</span><a class="kdsLink" href="{{ route('pos.index') }}">@include('ui.icon', ['name' => 'ArrowLeft'])<span>Voltar ao balcão</span></a></div>
    @include('pos.category-tabs', ['multiplier' => true])
    <div class="tiles">
        @forelse($sellable as $product)
        @php($existing = $mergeable->get($product->id))
        @php($price = \App\Support\Money::display(\App\Support\Money::line('1', $prices[$product->id]->unit_price)))
        <form class="tileForm" method="post" action="{{ route('pos.command','line') }}" data-pos-product="{{ mb_strtolower($product->name.' '.$product->code) }}" data-category="{{ $product->category_id }}">
            @include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="product_id" value="{{ $product->id }}">
            @if($existing)<input type="hidden" name="line_id" value="{{ $existing->id }}">@endif
            @if($product->base_unit === 'un')
            <input type="hidden" name="quantity" value="{{ $existing ? \App\Support\Money::quantityInput((string) \Brick\Math\BigDecimal::of($existing->quantity)->plus(1)) : '1' }}" data-tile-quantity data-base="{{ $existing ? \App\Support\Money::quantityInput($existing->quantity) : '0' }}">
            <button class="tile hue{{ \App\Support\CategoryStyle::hue($product->category) }} {{ $existing ? 'inCart' : '' }}" aria-label="Adicionar {{ $product->name }}, {{ $price }}"><span class="tileTop">@include('ui.icon', ['name' => \App\Support\CategoryStyle::icon($product->category), 'size' => 26])@if($existing)<span>{{ \App\Support\Money::quantityDisplay($existing->quantity) }} un</span>@endif</span><b>{{ $product->name }}</b><small>{{ $price }}</small></button>
            @else
            <div class="tile weighed hue{{ \App\Support\CategoryStyle::hue($product->category) }} {{ $existing ? 'inCart' : '' }}"><span class="tileTop">@include('ui.icon', ['name' => 'Scale', 'size' => 26])@if($existing)<span>{{ \App\Support\Money::quantityDisplay($existing->quantity) }} {{ $product->base_unit }}</span>@endif</span><b>{{ $product->name }}</b><small>{{ $price }} / {{ $product->base_unit }}</small>
                <span class="weigh"><label class="visually-hidden" for="quantity-{{ $product->id }}">Quantidade de {{ $product->name }} em {{ $product->base_unit }}</label><input class="form-control" inputmode="decimal" id="quantity-{{ $product->id }}" name="quantity" placeholder="{{ $product->base_unit }}" required><button class="tool" aria-label="Adicionar {{ $product->name }}">@include('ui.icon', ['name' => 'Plus'])</button></span></div>
            @endif
        </form>
        @empty
        <section class="noContent">@include('ui.icon', ['name' => 'PackageOpen', 'size' => 44])<h3>Sem produtos à venda</h3><p>Ative produtos e defina os preços no catálogo.</p></section>
        @endforelse
        <section class="noContent" data-filter-empty hidden>@include('ui.icon', ['name' => 'PackageOpen', 'size' => 44])<h3>Sem produtos</h3><p>Tente outra pesquisa.</p></section>
    </div>
</section>
<aside class="ticket" aria-label="Pedido #{{ $order->id }}">
    <div class="ticketLabels"><span>Produto</span><span>Qtd</span><span>Preço</span></div>
    <div class="ticketItems">
        @forelse($order->lines as $line)
        @php($isUnit = $line->unit === 'un')
        @php($quantity = \Brick\Math\BigDecimal::of($line->quantity))
        <article class="ticketLine">
            <div class="ticketRow"><div><b>{{ $line->name }}</b><small>{{ \App\Support\Money::display(\App\Support\Money::line('1', $line->unit_price)) }}{{ $isUnit ? '' : ' / '.$line->unit }}</small></div><strong>{{ \App\Support\Money::quantityDisplay($line->quantity) }}</strong><strong>{{ \App\Support\Money::display($line->total_cents) }}</strong></div>
            <div class="itemActions">
                @if($isUnit)<button class="tool" form="line-{{ $line->id }}-less" aria-label="Diminuir {{ $line->name }}" title="Diminuir {{ $line->name }}">@include('ui.icon', ['name' => 'Minus'])</button>@endif
                <input class="editQty" form="line-{{ $line->id }}" name="quantity" value="{{ \App\Support\Money::quantityInput($line->quantity) }}" inputmode="decimal" aria-label="Quantidade de {{ $line->name }} ({{ $line->unit }})" required>
                @if($isUnit)<button class="tool" form="line-{{ $line->id }}-more" aria-label="Aumentar {{ $line->name }}" title="Aumentar {{ $line->name }}">@include('ui.icon', ['name' => 'Plus'])</button>@endif
                <button type="button" class="btn noteBtn" data-open="nota-{{ $line->id }}">@include('ui.icon', ['name' => 'PencilLine']){{ $line->note ?: 'Nota' }}</button>
                <button class="tool removeLine" form="line-{{ $line->id }}-remove" aria-label="Remover {{ $line->name }}" title="Remover {{ $line->name }}">@include('ui.icon', ['name' => 'Trash2'])</button>
            </div>
            <form id="line-{{ $line->id }}" method="post" action="{{ route('pos.command','line') }}" hidden>@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="product_id" value="{{ $line->product_id }}"><input type="hidden" name="line_id" value="{{ $line->id }}"></form>
            @if($isUnit)
            <form id="line-{{ $line->id }}-less" method="post" action="{{ route('pos.command', $quantity->isGreaterThan(1) ? 'line' : 'remove-line') }}" hidden>@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="product_id" value="{{ $line->product_id }}"><input type="hidden" name="line_id" value="{{ $line->id }}"><input type="hidden" name="quantity" value="{{ \App\Support\Money::quantityInput((string) $quantity->minus(1)) }}"><input type="hidden" name="note" value="{{ $line->note }}"></form>
            <form id="line-{{ $line->id }}-more" method="post" action="{{ route('pos.command','line') }}" hidden>@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="product_id" value="{{ $line->product_id }}"><input type="hidden" name="line_id" value="{{ $line->id }}"><input type="hidden" name="quantity" value="{{ \App\Support\Money::quantityInput((string) $quantity->plus(1)) }}"><input type="hidden" name="note" value="{{ $line->note }}"></form>
            @endif
            <form id="line-{{ $line->id }}-remove" method="post" action="{{ route('pos.command','remove-line') }}" hidden>@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="line_id" value="{{ $line->id }}"></form>
        </article>
        @empty
        <section class="noContent">@include('ui.icon', ['name' => 'ShoppingBag', 'size' => 44])<h3>Pedido vazio</h3><p>Escolha um produto para começar.</p></section>
        @endforelse
    </div>
    <div class="ticketSummary">
        <div class="sumTitle"><div><b>Total</b><small>{{ $lines }} {{ $lines === 1 ? 'produto' : 'produtos' }}@if($order->discount_cents > 0) · Desconto −{{ \App\Support\Money::display($order->discount_cents) }}@endif</small></div><strong>{{ \App\Support\Money::display($net) }}</strong></div>
        <div class="ticketEnd"><button type="button" class="btn basic" data-open="opcoes">@include('ui.icon', ['name' => 'Ellipsis'])Opções</button><button class="btn payNow" form="confirmar-venda" @disabled($lines === 0)>@include('ui.icon', ['name' => 'Banknote'])Registar</button></div>
    </div>
</aside>
</main>
<form id="confirmar-venda" method="post" action="{{ route('pos.command','confirm') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}">
    @if($lines > 0 && \App\Actions\Erp\Consumption::active(auth()->user()))<x-drawer id="falta-stock" title="Registar com falta de stock">@include('pos.stock-shortage', ['prefix' => 'confirm-shortage', 'expanded' => true])<button class="btn mainBtn w-100 mt-3">Registar a venda</button></x-drawer>@endif
</form>
@foreach($order->lines as $line)
<x-drawer id="nota-{{ $line->id }}" :title="'Nota · '.$line->name"><div class="editForm"><label for="line-note-{{ $line->id }}">Observação<input class="form-control" form="line-{{ $line->id }}" id="line-note-{{ $line->id }}" name="note" value="{{ $line->note }}" maxlength="300" placeholder="Ex.: sem cebola"></label><button class="btn mainBtn" form="line-{{ $line->id }}">Guardar</button></div></x-drawer>
@endforeach
<x-drawer id="opcoes" title="Opções do pedido">
    <dl class="details"><div><dt>Subtotal</dt><dd>{{ \App\Support\Money::display($subtotal) }}</dd></div><div><dt>Desconto</dt><dd>{{ $order->discount_cents > 0 ? '−' : '' }}{{ \App\Support\Money::display($order->discount_cents) }}</dd></div><div><dt>Total</dt><dd>{{ \App\Support\Money::display($net) }}</dd></div><div><dt>Aberto em</dt><dd>{{ $order->created_at?->timezone('Africa/Maputo')->format('d/m/Y H:i') }}</dd></div></dl>
    @if($lines > 0)
    <div class="kMenu above">
        <form method="post" action="{{ route('pos.command','refresh') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><button class="btn">@include('ui.icon', ['name' => 'RefreshCw'])Atualizar preços</button></form>
        @if(\App\Actions\Erp\Consumption::active(auth()->user()))<button type="button" class="btn" data-open="falta-stock">@include('ui.icon', ['name' => 'Boxes'])Registar com falta de stock</button>@endif
    </div>
    <details class="fold"><summary>@include('ui.icon', ['name' => 'BadgePercent'])Desconto</summary>
        <form class="editForm" method="post" action="{{ route('pos.command','discount') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}">
            <p>Base: {{ \App\Support\Money::display($subtotal) }}. Substitui o desconto anterior; zero retira-o.@if($order->discount_cents > 0) Alterar linhas ou atualizar preços retira o desconto e exige nova autorização.@endif</p>
            <div class="pair"><label for="discount-kind">Tipo<select class="form-select" id="discount-kind" name="discount_kind"><option value="amount">Valor (MZN)</option><option value="percent">Percentagem</option></select></label>
            <label for="discount-value">Valor<input class="form-control" inputmode="decimal" id="discount-value" name="discount_value" required></label></div>
            @include('pos.approval',['prefix'=>'discount','approvalLabel'=>'gerente ou administrador'])<button class="btn mainBtn">Autorizar desconto</button>
        </form>
    </details>
    @endif
    <p class="fine">Documento interno de ensaio · não é fatura</p>
</x-drawer>
@endsection
