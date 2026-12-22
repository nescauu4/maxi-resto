@extends('cliente.layout')
@section('title', $session->table->name.' · Menu')
@section('session'){{ $session->table->name }} · código <strong data-session-code>{{ $session->code }}</strong>@endsection
@section('content')
<div class="heading"><div><h1>{{ $session->table->name }}</h1><p data-mvl-status role="status" aria-live="polite">Ligado ao servidor.</p></div></div>
<p class="none">Mostre o código <strong>{{ $session->code }}</strong> ao garçom se ele pedir. Só vê os pedidos feitos neste telemóvel.</p>
<div class="twoButtons">
<form method="post" action="{{ route('cliente.call', 'garcom') }}">@csrf<button class="btn basic">@include('ui.icon', ['name' => 'BellRing'])Chamar o garçom</button></form>
<form method="post" action="{{ route('cliente.call', 'conta') }}">@csrf<button class="btn basic">@include('ui.icon', ['name' => 'ReceiptText'])Pedir a conta</button></form>
</div>
<div data-mvl-live data-url="{{ route('cliente.live') }}">@include('cliente.orders')</div>

<form method="post" action="{{ route('cliente.review') }}" aria-labelledby="menu-title">@csrf
<section class="panel"><div class="panelTop"><h2 id="menu-title">Menu</h2></div>
@if($menu->isNotEmpty())
<div class="tillSearch"><label class="find" for="menu-filter">@include('ui.icon', ['name' => 'Search'])<span class="visually-hidden">Procurar no menu</span><input id="menu-filter" type="search" placeholder="Procurar no menu" data-pos-filter></label></div>
<nav class="family" aria-label="Categorias"><button type="button" class="btn choice on" aria-pressed="true" data-category-filter="" data-category-label="Todos">@include('ui.icon', ['name' => 'LayoutGrid'])Todos</button>
@foreach($menu as $category => $entries)<button type="button" class="btn choice" aria-pressed="false" data-category-filter="{{ $entries->first()['product']->category_id }}" data-category-label="{{ $category }}">@include('ui.icon', ['name' => \App\Support\CategoryStyle::icon($entries->first()['product']->category)]){{ $category }}</button>@endforeach</nav>
@endif
<div class="phoneItems">
@forelse($menu as $category => $entries)
@foreach($entries as $entry)
@php($product = $entry['product'])
<div class="phoneItem hue{{ \App\Support\CategoryStyle::hue($product->category) }}" data-pos-product="{{ mb_strtolower($product->name.' '.$category) }}" data-category="{{ $product->category_id }}">
<div class="phoneItemTop">@include('ui.icon', ['name' => \App\Support\CategoryStyle::icon($product->category), 'size' => 22])<label for="m-{{ $product->id }}"><b>{{ $product->name }}</b></label><small>{{ \App\Support\Money::unitDisplay($entry['price']->unit_price) }} MZN{{ $product->base_unit !== 'un' ? ' / '.$product->base_unit : '' }}</small></div>
<div class="phoneItemFields"><input class="form-control" id="m-{{ $product->id }}" name="items[{{ $product->id }}][quantity]" inputmode="decimal" placeholder="0" value="{{ old('items.'.$product->id.'.quantity') }}" aria-label="Quantidade de {{ $product->name }}">
<input class="form-control" name="items[{{ $product->id }}][note]" maxlength="300" placeholder="Observação (opcional)" value="{{ old('items.'.$product->id.'.note') }}" aria-label="Observação para {{ $product->name }}">
<button type="button" class="btn basic" data-step-up="m-{{ $product->id }}" aria-label="Juntar um {{ $product->name }}">@include('ui.icon', ['name' => 'Plus'])</button></div>
</div>
@endforeach
@empty<section class="noContent">@include('ui.icon', ['name' => 'PackageOpen', 'size' => 44])<h3>Menu sem produtos</h3><p>O menu ainda não tem produtos disponíveis. Peça ajuda ao garçom.</p></section>@endforelse
@if($menu->isNotEmpty())<section class="noContent" data-filter-empty hidden>@include('ui.icon', ['name' => 'PackageOpen', 'size' => 44])<h3>Sem produtos</h3><p>Tente outra pesquisa.</p></section>@endif
</div></section>
@if($menu->isNotEmpty())<div class="phoneBar"><button class="btn payNow">@include('ui.icon', ['name' => 'ShoppingBag'])Rever o pedido</button></div>@endif
</form>
@endsection
