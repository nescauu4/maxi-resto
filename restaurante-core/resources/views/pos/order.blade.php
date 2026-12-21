@extends('pos.layout')
@section('heading','Pedido #'.$order->id)
@section('pos-fill', true)
@section('pos-content')
@php
    $net = (int) $order->lines->sum('total_cents') - $order->discount_cents;
    // A tap on a product already in the ticket (without a note) adds to that line instead of opening another.
    $mergeable = $order->lines->filter(fn ($line) => blank($line->note))->keyBy('product_id');
@endphp
<div class="pos-sell">
<nav class="pos-rail" aria-label="Categorias">@include('pos.categories')</nav>
<section class="pos-catalog" aria-label="Adicionar produtos">
    <h2 class="visually-hidden">Adicionar produtos</h2>
    @include('pos.product-bar')
    <div class="pos-grid">
        @forelse($products as $product)@if($prices[$product->id])
        @php($existing = $mergeable->get($product->id))
        <form class="pos-tile-form" method="post" action="{{ route('pos.command','line') }}" data-pos-product="{{ mb_strtolower($product->name.' '.$product->code) }}" data-category="{{ $product->category_id }}">
            @include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="product_id" value="{{ $product->id }}">
            @if($existing)<input type="hidden" name="line_id" value="{{ $existing->id }}">@endif
            @if($product->base_unit === 'un')
            <input type="hidden" name="quantity" value="{{ $existing ? \App\Support\Money::quantityInput((string) \Brick\Math\BigDecimal::of($existing->quantity)->plus(1)) : '1' }}" data-tile-quantity data-base="{{ $existing ? \App\Support\Money::quantityInput($existing->quantity) : '0' }}">
            <button class="pos-tile pos-tone-{{ $product->category_id % 8 }}"><span class="pos-tile-mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}</span><span class="pos-tile-name">{{ $product->name }}</span><span class="pos-tile-price">{{ \App\Support\Money::display(\App\Support\Money::line('1', $prices[$product->id]->unit_price)) }}</span>@if($existing)<span class="pos-tile-count">{{ \App\Support\Money::quantityDisplay($existing->quantity) }}</span>@endif</button>
            @else
            <div class="pos-tile pos-tile-weighed pos-tone-{{ $product->category_id % 8 }}"><span class="pos-tile-mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}</span><span class="pos-tile-name">{{ $product->name }}</span><span class="pos-tile-price">{{ \App\Support\Money::display(\App\Support\Money::line('1', $prices[$product->id]->unit_price)) }} / {{ $product->base_unit }}</span>
                <span class="pos-tile-weigh"><label class="visually-hidden" for="quantity-{{ $product->id }}">Quantidade em {{ $product->base_unit }}</label><input class="form-control form-control-sm" inputmode="decimal" id="quantity-{{ $product->id }}" name="quantity" placeholder="{{ $product->base_unit }}" required><button class="pos-weigh-add" aria-label="Adicionar {{ $product->name }}">@include('pos.icon', ['name' => 'plus'])</button></span></div>
            @endif
        </form>
        @endif
        @empty<p class="text-secondary">Ative produtos e defina os preços no catálogo.</p>@endforelse
    </div>
</section>

<section class="pos-ticket" aria-label="Pedido em rascunho">
    <header class="pos-ticket-head">
        <div><h2 class="pos-ticket-title">Pedido #{{ $order->id }}</h2><p class="pos-ticket-sub">{{ $order->lines->count() === 0 ? 'Sem produtos' : $order->lines->count().' '.($order->lines->count() === 1 ? 'linha' : 'linhas') }}</p></div>
        <a class="pos-ghost" href="{{ route('pos.index') }}">@include('pos.icon', ['name' => 'list'])Pedidos</a>
    </header>
    <div class="pos-ticket-lines">
        @forelse($order->lines as $line)
        <details class="pos-line">
            <summary><span class="pos-line-qty">{{ \App\Support\Money::quantityDisplay($line->quantity) }}{{ $line->unit === 'un' ? '×' : ' '.$line->unit }}</span><span class="pos-line-name">{{ $line->name }}@if($line->note)<small>{{ $line->note }}</small>@endif</span><span class="pos-line-total">{{ \App\Support\Money::display($line->total_cents) }}</span></summary>
            <div class="pos-line-edit">
                <div class="pos-stepper">
                    @if($line->unit === 'un')
                    <form method="post" action="{{ route('pos.command', \Brick\Math\BigDecimal::of($line->quantity)->isGreaterThan(1) ? 'line' : 'remove-line') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="product_id" value="{{ $line->product_id }}"><input type="hidden" name="line_id" value="{{ $line->id }}"><input type="hidden" name="quantity" value="{{ \App\Support\Money::quantityInput((string) \Brick\Math\BigDecimal::of($line->quantity)->minus(1)) }}"><input type="hidden" name="note" value="{{ $line->note }}"><button class="pos-step" aria-label="Menos um {{ $line->name }}">−</button></form>
                    <form method="post" action="{{ route('pos.command','line') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="product_id" value="{{ $line->product_id }}"><input type="hidden" name="line_id" value="{{ $line->id }}"><input type="hidden" name="quantity" value="{{ \App\Support\Money::quantityInput((string) \Brick\Math\BigDecimal::of($line->quantity)->plus(1)) }}"><input type="hidden" name="note" value="{{ $line->note }}"><button class="pos-step" aria-label="Mais um {{ $line->name }}">+</button></form>
                    @endif
                    <form method="post" action="{{ route('pos.command','remove-line') }}" class="ms-auto">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="line_id" value="{{ $line->id }}"><button class="pos-ghost text-danger">Remover</button></form>
                </div>
                <form method="post" action="{{ route('pos.command','line') }}" class="pos-line-form">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="product_id" value="{{ $line->product_id }}"><input type="hidden" name="line_id" value="{{ $line->id }}">
                    <label for="line-quantity-{{ $line->id }}">Quantidade ({{ $line->unit }})</label><input class="form-control" inputmode="decimal" id="line-quantity-{{ $line->id }}" name="quantity" value="{{ \App\Support\Money::quantityInput($line->quantity) }}" required>
                    <label for="line-note-{{ $line->id }}">Observação</label><input class="form-control" id="line-note-{{ $line->id }}" name="note" value="{{ $line->note }}" maxlength="300" placeholder="Ex.: sem cebola">
                    <button class="btn btn-outline-dark">Guardar</button>
                </form>
            </div>
        </details>
        @empty
        <div class="pos-ticket-empty">@include('pos.icon', ['name' => 'plus', 'class' => 'pos-ticket-empty-icon'])<p>Toque num produto para o adicionar ao pedido.</p></div>
        @endforelse
    </div>
    <footer class="pos-ticket-foot">
        @if($order->discount_cents > 0)
        <p class="pos-ticket-row"><span>Subtotal</span><span>{{ \App\Support\Money::display((int) $order->lines->sum('total_cents')) }}</span></p>
        <p class="pos-ticket-row"><span>Desconto autorizado</span><span>−{{ \App\Support\Money::display($order->discount_cents) }}</span></p>
        <p class="small text-secondary mb-2">Alterar linhas ou atualizar preços retira o desconto e exige nova autorização.</p>
        @endif
        <p class="pos-ticket-total"><span>Total</span><strong>{{ \App\Support\Money::display($net) }}</strong></p>
        @if($order->lines->isNotEmpty())
        <div class="pos-ticket-tools">
            <details class="pos-tool"><summary>@include('pos.icon', ['name' => 'tag'])Desconto</summary>
                <form method="post" action="{{ route('pos.command','discount') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}">
                    <p class="small mt-2">Base: {{ \App\Support\Money::display((int) $order->lines->sum('total_cents')) }}. Substitui o desconto anterior; zero retira-o.</p>
                    <div class="row g-2"><div class="col-6"><label class="form-label small" for="discount-kind">Tipo</label><select class="form-select" id="discount-kind" name="discount_kind"><option value="amount">Valor (MZN)</option><option value="percent">Percentagem</option></select></div>
                    <div class="col-6"><label class="form-label small" for="discount-value">Valor</label><input class="form-control" inputmode="decimal" id="discount-value" name="discount_value" required></div></div>
                    @include('pos.approval',['prefix'=>'discount','approvalLabel'=>'gerente ou administrador'])<button class="btn btn-outline-dark mt-3 w-100">Autorizar desconto</button></form>
            </details>
            <form method="post" action="{{ route('pos.command','refresh') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><button class="pos-ghost">@include('pos.icon', ['name' => 'refresh'])Atualizar preços</button></form>
        </div>
        <form method="post" action="{{ route('pos.command','confirm') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}">@include('pos.stock-shortage', ['prefix' => 'confirm-shortage'])
            <button class="pos-charge">Cobrar <span>{{ \App\Support\Money::display($net) }}</span></button></form>
        <p class="pos-ticket-hint">Cobrar confirma a venda com estes produtos e valores; o pagamento é no passo seguinte.</p>
        @endif
    </footer>
</section>
</div>
@endsection
