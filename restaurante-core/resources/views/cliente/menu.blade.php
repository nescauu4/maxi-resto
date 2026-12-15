@extends('cliente.layout')
@section('title', $session->table->name.' · Menu')
@section('session'){{ $session->table->name }} · código <strong data-session-code>{{ $session->code }}</strong>@endsection
@section('content')
<p class="small mb-2" data-mvl-status role="status" aria-live="polite">Ligado ao servidor.</p>
<p class="small text-secondary">Mostre o código <strong>{{ $session->code }}</strong> ao garçom se ele pedir. Só vê os pedidos feitos neste telemóvel.</p>
<div class="row g-2 mb-3">
<form class="col-6" method="post" action="{{ route('cliente.call', 'garcom') }}">@csrf<button class="btn btn-outline-dark btn-lg w-100 h-100">Chamar o garçom</button></form>
<form class="col-6" method="post" action="{{ route('cliente.call', 'conta') }}">@csrf<button class="btn btn-outline-dark btn-lg w-100 h-100">Pedir a conta</button></form>
</div>
<div data-mvl-live data-url="{{ route('cliente.live') }}">@include('cliente.orders')</div>

<form method="post" action="{{ route('cliente.review') }}" aria-labelledby="menu-title">@csrf
<h2 class="h5 mt-4" id="menu-title">Menu</h2>
<label class="visually-hidden" for="menu-filter">Procurar no menu</label><input class="form-control form-control-lg mb-3" id="menu-filter" type="search" placeholder="Procurar no menu" data-pos-filter>
@forelse($menu as $category => $entries)
<section class="workspace-card mb-3" data-pos-category><h3 class="h6 text-secondary">{{ $category }}</h3>
@foreach($entries as $entry)
@php($product = $entry['product'])
<div class="border-bottom py-2" data-pos-product="{{ mb_strtolower($product->name.' '.$category) }}">
<div class="d-flex justify-content-between gap-2"><label class="fw-semibold" for="m-{{ $product->id }}">{{ $product->name }}</label><span class="text-nowrap">{{ \App\Support\Money::unitDisplay($entry['price']->unit_price) }} MZN{{ $product->base_unit !== 'un' ? ' / '.$product->base_unit : '' }}</span></div>
<div class="row g-2 mt-1"><div class="col-4"><input class="form-control" id="m-{{ $product->id }}" name="items[{{ $product->id }}][quantity]" inputmode="decimal" placeholder="0" value="{{ old('items.'.$product->id.'.quantity') }}" aria-label="Quantidade de {{ $product->name }}"></div>
<div class="col-8"><input class="form-control" name="items[{{ $product->id }}][note]" maxlength="300" placeholder="Observação (opcional)" value="{{ old('items.'.$product->id.'.note') }}" aria-label="Observação para {{ $product->name }}"></div></div>
</div>
@endforeach
</section>
@empty<p class="text-secondary">O menu ainda não tem produtos disponíveis. Peça ajuda ao garçom.</p>@endforelse
@if($menu->isNotEmpty())<div class="mvl-sticky-action"><button class="btn btn-dark btn-lg w-100">Rever o pedido</button></div>@endif
</form>
@endsection
