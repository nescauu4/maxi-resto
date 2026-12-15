@extends('pos.layout')
@section('heading','Pedido #'.$order->id)
@section('pos-content')
<div class="row g-4"><section class="col-lg-7">
<h2 class="h5">Adicionar produtos</h2><label class="form-label visually-hidden" for="product-filter">Procurar produto</label><input class="form-control mb-3" type="search" id="product-filter" data-pos-filter placeholder="Procurar por produto ou código…">
<div class="row g-3">@forelse($products as $product)@if($prices[$product->id])
<div class="col-sm-6" data-pos-product="{{ mb_strtolower($product->name.' '.$product->code) }}"><form class="workspace-card h-100" method="post" action="{{ route('pos.command','line') }}">
@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="product_id" value="{{ $product->id }}">
<p class="small text-secondary mb-1">{{ $product->category->name }} · {{ $product->code }}</p><h3 class="h6">{{ $product->name }}</h3><p class="mb-2">{{ $prices[$product->id]->unit_price }} MZN / {{ $product->base_unit }}</p>
<label class="form-label small" for="quantity-{{ $product->id }}">Quantidade</label><div class="d-flex gap-2"><input class="form-control" inputmode="decimal" id="quantity-{{ $product->id }}" name="quantity" value="1" required><button class="btn btn-dark">Adicionar</button></div>
</form></div>@endif @empty<p class="text-secondary">Ative produtos e defina os preços no catálogo.</p>@endforelse</div>
</section><section class="col-lg-5"><div class="workspace-card"><h2 class="h5">Pedido em rascunho</h2><p class="small text-secondary">Os preços são validados pelo servidor. Nada foi enviado à cozinha.</p>
@forelse($order->lines as $line)
<div class="border-top py-3"><div class="d-flex justify-content-between gap-2"><strong>{{ $line->name }}</strong><strong>{{ \App\Support\Money::display($line->total_cents) }}</strong></div>
<form class="mt-2" method="post" action="{{ route('pos.command','line') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="product_id" value="{{ $line->product_id }}"><input type="hidden" name="line_id" value="{{ $line->id }}">
<label class="form-label small" for="line-quantity-{{ $line->id }}">Quantidade ({{ $line->unit }})</label><div class="d-flex gap-2"><input class="form-control" inputmode="decimal" id="line-quantity-{{ $line->id }}" name="quantity" value="{{ \App\Support\Money::quantityInput($line->quantity) }}" required><button class="btn btn-outline-dark btn-sm">Atualizar</button></div>
<label class="form-label small mt-2" for="line-note-{{ $line->id }}">Observação</label><input class="form-control form-control-sm" id="line-note-{{ $line->id }}" name="note" value="{{ $line->note }}" maxlength="300"></form>
<form class="mt-2" method="post" action="{{ route('pos.command','remove-line') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="line_id" value="{{ $line->id }}"><button class="btn btn-link btn-sm text-secondary p-0">Remover linha</button></form>
</div>@empty<p class="text-secondary">Adicione o primeiro produto.</p>@endforelse
@if($order->discount_cents > 0)<p class="small mt-3">Desconto autorizado: <strong>{{ \App\Support\Money::display($order->discount_cents) }}</strong>. Alterar linhas ou atualizar preços retira este desconto e exige nova autorização.</p>@endif
<div class="border-top pt-3 d-flex justify-content-between"><strong>Total</strong><strong>{{ \App\Support\Money::display((int)$order->lines->sum('total_cents') - $order->discount_cents) }}</strong></div>
@if($order->lines->isNotEmpty())
<details class="mt-3"><summary>Aplicar ou substituir desconto</summary><form method="post" action="{{ route('pos.command','discount') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}">
<p class="small mt-3">Base bruta: {{ \App\Support\Money::display((int)$order->lines->sum('total_cents')) }}. O desconto substitui o anterior; valor zero retira-o.</p>
<label class="form-label" for="discount-kind">Tipo</label><select class="form-select mb-3" id="discount-kind" name="discount_kind"><option value="amount">Valor em MZN</option><option value="percent">Percentagem</option></select>
<label class="form-label" for="discount-value">Valor do desconto</label><input class="form-control" inputmode="decimal" id="discount-value" name="discount_value" required>
@include('pos.approval',['prefix'=>'discount','approvalLabel'=>'gerente ou administrador'])<button class="btn btn-outline-dark mt-3">Autorizar desconto</button></form></details>
<form class="mt-3" method="post" action="{{ route('pos.command','confirm') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}">@include('pos.stock-shortage', ['prefix' => 'confirm-shortage'])<button class="btn btn-dark btn-lg w-100 mt-2">Confirmar venda interna</button></form>
<p class="small text-secondary mt-2">A confirmação fixa os produtos e valores. O pagamento é feito no passo seguinte.</p>
<form method="post" action="{{ route('pos.command','refresh') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><button class="btn btn-outline-secondary btn-sm">Atualizar preços do catálogo</button></form>@endif
</div></section></div>
@endsection

