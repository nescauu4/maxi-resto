@extends('mvl.layout')
@section('heading', $account->label())
@section('back', route('mvl.index'))
@section('mvl-content')
@php($open = $account->state === 'open')
@php($unsentItems = $account->items->filter(fn ($item) => $item->unsent()->isPositive()))
<div data-mvl-live data-url="{{ route('mvl.tables.live', $account->id) }}">@include('mvl.live')</div>
@if($open)
@if($unsentItems->isNotEmpty())
<form class="workspace-card mb-3" method="post" action="{{ route('mvl.command', 'table-send') }}" data-mvl-form>@include('pos.key', ['version' => $account->version])
<input type="hidden" name="account_id" value="{{ $account->id }}">
<h2 class="h6">Enviar para a cozinha</h2>
@foreach($unsentItems as $item)
<div class="row g-2 align-items-center mb-2"><label class="col-7 col-form-label" for="send-{{ $item->id }}">{{ $item->name }} <span class="small text-secondary d-block">até {{ \App\Support\Money::quantityDisplay((string) $item->unsent()) }} {{ $item->unit }}</span></label>
<div class="col-5"><input class="form-control form-control-lg" id="send-{{ $item->id }}" name="quantities[{{ $item->id }}]" inputmode="decimal" value="{{ \App\Support\Money::quantityInput((string) $item->unsent()) }}"></div></div>
@endforeach
<button class="btn btn-dark btn-lg w-100">Enviar para a cozinha</button></form>
@endif

<section class="workspace-card mb-3" aria-labelledby="add-title"><h2 class="h6" id="add-title">Adicionar produto</h2>
<label class="visually-hidden" for="mvl-filter">Procurar produto</label><input class="form-control form-control-lg mb-2" id="mvl-filter" type="search" placeholder="Procurar produto" data-pos-filter>
<div class="mvl-products">
@forelse($products as $product)
@php($price = $prices[$product->id])
<form class="border-bottom py-2" method="post" action="{{ route('mvl.command', 'table-item') }}" data-pos-product="{{ mb_strtolower($product->name.' '.$product->code.' '.$product->category->name) }}" data-mvl-form>
@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}"><input type="hidden" name="product_id" value="{{ $product->id }}">
<div class="d-flex justify-content-between gap-2"><strong>{{ $product->name }}</strong><span class="text-nowrap">{{ $price ? \App\Support\Money::unitDisplay($price->unit_price).' MZN' : 'Sem preço' }}</span></div>
@if($price)
<div class="row g-2 mt-1"><div class="col-4"><label class="visually-hidden" for="q-{{ $product->id }}">Quantidade de {{ $product->name }}</label><input class="form-control" id="q-{{ $product->id }}" name="quantity" inputmode="decimal" value="1" required></div>
<div class="col-8"><label class="visually-hidden" for="n-{{ $product->id }}">Observação para {{ $product->name }}</label><input class="form-control" id="n-{{ $product->id }}" name="note" maxlength="300" placeholder="Observação (opcional)"></div>
<div class="col-12"><button class="btn btn-outline-dark w-100">Adicionar {{ $product->name }}</button></div></div>
@endif
</form>
@empty<p class="text-secondary mb-0">Sem produtos ativos no catálogo.</p>@endforelse
</div></section>

<section class="workspace-card mb-3" aria-labelledby="bill-title"><h2 class="h6" id="bill-title">Conta</h2>
<p class="small text-secondary">O garçom não recebe pagamentos: pede a conta e o caixa cobra.</p>
<form method="post" action="{{ route('mvl.command', 'bill-request') }}" data-mvl-form>@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<button class="btn btn-outline-dark btn-lg w-100">{{ $account->billPending() ? 'Conta já pedida ao caixa' : 'Pedir a conta ao caixa' }}</button></form>
</section>

<details class="workspace-card mb-3"><summary class="h6 mb-0">Juntar mesa ou cancelar item</summary>
@if($freeTables->isNotEmpty())
<form class="d-flex gap-2 mt-3" method="post" action="{{ route('mvl.command', 'table-add') }}" data-mvl-form>@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<label class="visually-hidden" for="join-table">Mesa a juntar</label><select class="form-select" id="join-table" name="table_id">@foreach($freeTables as $table)<option value="{{ $table->id }}">{{ $table->name }}</option>@endforeach</select>
<button class="btn btn-outline-dark text-nowrap">Juntar mesa</button></form>
@endif
@php($cancellable = $account->items->filter(fn ($item) => $item->remaining()->isPositive()))
@if($cancellable->isNotEmpty())
<form class="mt-3" method="post" action="{{ route('mvl.command', 'table-cancel-item') }}" data-mvl-form>@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<p class="small text-secondary">Cancelar exige o gerente presente, com o próprio acesso (PG-08).</p>
<label class="form-label" for="cancel-item">Item</label><select class="form-select" id="cancel-item" name="item_id">@foreach($cancellable as $item)<option value="{{ $item->id }}">{{ $item->name }} (até {{ \App\Support\Money::quantityDisplay((string) $item->remaining()) }})</option>@endforeach</select>
<label class="form-label mt-2" for="cancel-quantity">Quantidade</label><input class="form-control" id="cancel-quantity" name="quantity" inputmode="decimal" required>
<label class="form-label mt-2" for="cancel-state">Já foi usado?</label><select class="form-select" id="cancel-state" name="physical_state"><option value="not_used">Ainda não usado</option><option value="used">Já usado</option></select>
<label class="form-label mt-2" for="cancel-destination">Destino (se já usado)</label><input class="form-control" id="cancel-destination" name="destination" maxlength="300">
@include('pos.approval', ['prefix' => 'cancel', 'reasonLabel' => 'Motivo do cancelamento'])
<button class="btn btn-outline-danger w-100 mt-3">Autorizar cancelamento</button></form>
@endif
</details>
@endif
@endsection
