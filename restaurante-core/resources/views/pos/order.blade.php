@extends('pos.layout')
@section('heading','Pedido #'.$order->id)
@section('ds', true)
@section('pos-fill', true)
@section('pos-content')
@php
    $subtotal = (int) $order->lines->sum('total_cents');
    $net = $subtotal - $order->discount_cents;
    // A tap on a product already in the ticket (without a note) adds to that line instead of opening another.
    $mergeable = $order->lines->filter(fn ($line) => blank($line->note))->keyBy('product_id');
    $sellable = $products->filter(fn ($product) => $prices[$product->id] ?? null);
@endphp
<section class="sell-products" aria-label="Adicionar produtos">
    <div class="page-head">
        <div><h1>Adicionar produtos</h1><p>Pedido #{{ $order->id }} · Balcão · {{ $order->created_at?->timezone('Africa/Maputo')->format('d/m/Y H:i') }}</p></div>
        <a class="btn btn-secondary" href="{{ route('pos.index') }}">@include('ui.icon', ['name' => 'back'])Voltar ao balcão</a>
    </div>
    @include('pos.category-tabs', ['multiplier' => true])
    <div class="section-title"><h2 data-category-title>Todos os produtos</h2><span class="small" data-product-count>{{ $sellable->count() }} {{ $sellable->count() === 1 ? 'produto' : 'produtos' }}</span></div>
    <div class="products-grid">
        @forelse($sellable as $product)
        @php($existing = $mergeable->get($product->id))
        @php($kind = \App\Support\CategoryStyle::of($product->category))
        @php($price = \App\Support\Money::display(\App\Support\Money::line('1', $prices[$product->id]->unit_price)))
        <form class="product-form" method="post" action="{{ route('pos.command','line') }}" data-pos-product="{{ mb_strtolower($product->name.' '.$product->code) }}" data-category="{{ $product->category_id }}">
            @include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="product_id" value="{{ $product->id }}">
            @if($existing)<input type="hidden" name="line_id" value="{{ $existing->id }}">@endif
            @if($product->base_unit === 'un')
            <input type="hidden" name="quantity" value="{{ $existing ? \App\Support\Money::quantityInput((string) \Brick\Math\BigDecimal::of($existing->quantity)->plus(1)) : '1' }}" data-tile-quantity data-base="{{ $existing ? \App\Support\Money::quantityInput($existing->quantity) : '0' }}">
            <button class="product {{ $existing ? 'is-selected' : '' }}" aria-label="Adicionar {{ $product->name }}, {{ $price }}">
                <span class="product-meta"><span class="category-name"><span class="icon-chip {{ $kind }}">@include('ui.icon', ['name' => $kind])</span>{{ $product->category?->name }}</span>@if($existing)<span class="selection-count">{{ \App\Support\Money::quantityDisplay($existing->quantity) }}</span>@endif</span>
                <span class="product-name">{{ $product->name }}</span>
                <span class="between"><strong class="price">{{ $price }}</strong><span class="plus" aria-hidden="true">+</span></span>
            </button>
            @else
            <div class="product product-weighed {{ $existing ? 'is-selected' : '' }}">
                <span class="product-meta"><span class="category-name"><span class="icon-chip weight">@include('ui.icon', ['name' => 'weight'])</span>{{ $product->category?->name }}</span>@if($existing)<span class="selection-count">{{ \App\Support\Money::quantityDisplay($existing->quantity) }}</span>@endif</span>
                <span class="product-name">{{ $product->name }}</span>
                <span class="weigh-row"><span class="price">{{ $price }} / {{ $product->base_unit }}</span><label class="sr-only" for="quantity-{{ $product->id }}">Quantidade de {{ $product->name }} em {{ $product->base_unit }}</label><input class="form-control" inputmode="decimal" id="quantity-{{ $product->id }}" name="quantity" placeholder="{{ $product->base_unit }}" required><button class="plus" aria-label="Adicionar {{ $product->name }}">+</button></span>
            </div>
            @endif
        </form>
        @empty
        <div class="empty">@include('ui.icon', ['name' => 'catalog'])<strong>Sem produtos à venda</strong><p>Ative produtos e defina os preços no catálogo.</p></div>
        @endforelse
    </div>
    <p class="small muted mt-3" data-filter-empty hidden>Nenhum produto corresponde à pesquisa.</p>
</section>

<aside class="receipt" aria-label="Pedido em rascunho">
    <div class="receipt-header">
        <div class="between"><h2>Pedido #{{ $order->id }}</h2><span class="badge badge-amber">Rascunho</span></div>
        <p>Balcão · {{ $order->lines->count() === 0 ? 'sem produtos' : $order->lines->count().' '.($order->lines->count() === 1 ? 'linha' : 'linhas') }}</p>
    </div>
    <div class="receipt-list">
        @forelse($order->lines as $line)
        @php($isUnit = $line->unit === 'un')
        @php($quantity = \Brick\Math\BigDecimal::of($line->quantity))
        <article class="receipt-line">
            <div class="receipt-item">
                <div><strong>{{ $line->name }}</strong><div class="small muted">{{ \App\Support\Money::display(\App\Support\Money::line('1', $line->unit_price)) }} / {{ $line->unit }}</div></div>
                <strong class="nowrap">{{ \App\Support\Money::display($line->total_cents) }}</strong>
            </div>
            <div class="between">
                <div class="quantity-control">
                    @if($isUnit)<button form="line-{{ $line->id }}-less" aria-label="Diminuir {{ $line->name }}">−</button>@endif
                    <input form="line-{{ $line->id }}" name="quantity" value="{{ \App\Support\Money::quantityInput($line->quantity) }}" inputmode="decimal" aria-label="Quantidade de {{ $line->name }} ({{ $line->unit }})" required>
                    @if($isUnit)<button form="line-{{ $line->id }}-more" aria-label="Aumentar {{ $line->name }}">+</button>@else<span class="quantity-unit">{{ $line->unit }}</span>@endif
                </div>
                <button class="remove-btn" form="line-{{ $line->id }}-remove" aria-label="Remover {{ $line->name }}">×</button>
            </div>
            <div class="line-note">
                <label class="sr-only" for="line-note-{{ $line->id }}">Observação de {{ $line->name }}</label>
                <input class="form-control" form="line-{{ $line->id }}" id="line-note-{{ $line->id }}" name="note" value="{{ $line->note }}" maxlength="300" placeholder="Observação (ex.: sem cebola)">
                <button class="btn btn-secondary btn-sm" form="line-{{ $line->id }}">Guardar</button>
            </div>
            <form id="line-{{ $line->id }}" method="post" action="{{ route('pos.command','line') }}" hidden>@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="product_id" value="{{ $line->product_id }}"><input type="hidden" name="line_id" value="{{ $line->id }}"></form>
            @if($isUnit)
            <form id="line-{{ $line->id }}-less" method="post" action="{{ route('pos.command', $quantity->isGreaterThan(1) ? 'line' : 'remove-line') }}" hidden>@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="product_id" value="{{ $line->product_id }}"><input type="hidden" name="line_id" value="{{ $line->id }}"><input type="hidden" name="quantity" value="{{ \App\Support\Money::quantityInput((string) $quantity->minus(1)) }}"><input type="hidden" name="note" value="{{ $line->note }}"></form>
            <form id="line-{{ $line->id }}-more" method="post" action="{{ route('pos.command','line') }}" hidden>@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="product_id" value="{{ $line->product_id }}"><input type="hidden" name="line_id" value="{{ $line->id }}"><input type="hidden" name="quantity" value="{{ \App\Support\Money::quantityInput((string) $quantity->plus(1)) }}"><input type="hidden" name="note" value="{{ $line->note }}"></form>
            @endif
            <form id="line-{{ $line->id }}-remove" method="post" action="{{ route('pos.command','remove-line') }}" hidden>@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="line_id" value="{{ $line->id }}"></form>
        </article>
        @empty
        <div class="empty">@include('ui.icon', ['name' => 'draft'])<strong>Pedido vazio</strong><p>Toque num produto para o adicionar ao pedido.</p></div>
        @endforelse
    </div>
    @if($order->lines->isNotEmpty())
    <div class="receipt-actions">
        <form method="post" action="{{ route('pos.command','refresh') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><button class="btn btn-secondary w-100">Atualizar preços</button></form>
        <details class="receipt-tool"><summary class="btn btn-secondary w-100">Desconto</summary>
            <form class="stack" method="post" action="{{ route('pos.command','discount') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}">
                <p class="small muted">Base: {{ \App\Support\Money::display($subtotal) }}. Substitui o desconto anterior; zero retira-o.</p>
                <div class="grid grid-2"><div><label class="form-label small" for="discount-kind">Tipo</label><select class="form-select" id="discount-kind" name="discount_kind"><option value="amount">Valor (MZN)</option><option value="percent">Percentagem</option></select></div>
                <div><label class="form-label small" for="discount-value">Valor</label><input class="form-control" inputmode="decimal" id="discount-value" name="discount_value" required></div></div>
                @include('pos.approval',['prefix'=>'discount','approvalLabel'=>'gerente ou administrador'])<button class="btn btn-secondary w-100">Autorizar desconto</button>
            </form>
        </details>
    </div>
    @endif
    <div class="checkout">
        <div class="summary-line"><span>Subtotal</span><strong>{{ \App\Support\Money::display($subtotal) }}</strong></div>
        <div class="summary-line"><span>Desconto</span><strong>{{ $order->discount_cents > 0 ? '−' : '' }}{{ \App\Support\Money::display($order->discount_cents) }}</strong></div>
        <div class="summary-line summary-total"><span>Total</span><strong>{{ \App\Support\Money::display($net) }}</strong></div>
        @if($order->discount_cents > 0)<small>Alterar linhas ou atualizar preços retira o desconto e exige nova autorização.</small>@endif
        @if($order->lines->isNotEmpty())
        <form method="post" action="{{ route('pos.command','confirm') }}" class="stack">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}">@include('pos.stock-shortage', ['prefix' => 'confirm-shortage'])
            <button class="btn btn-primary w-100"><span>Cobrar</span><strong>{{ \App\Support\Money::display($net) }} @include('ui.icon', ['name' => 'forward'])</strong></button></form>
        @endif
        <small>Documento interno de ensaio · não é fatura</small>
    </div>
</aside>
@endsection
