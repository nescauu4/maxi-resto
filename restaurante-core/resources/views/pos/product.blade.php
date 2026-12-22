@extends('layouts.backoffice')
@section('title', $product->name.' · Produtos')
@section('stage')
<div class="crumb"><div><a href="{{ route('pos.catalog') }}">Produtos</a><span>/</span>{{ $product->name }}</div><section><a class="btn basic" href="{{ route('pos.catalog') }}">@include('ui.icon', ['name' => 'ArrowLeft'])Voltar</a></section></div>
<div class="twoThirds">
<section class="panel"><div class="panelTop"><h2>Dados do produto</h2><span class="flag {{ $product->active && $product->pos_enabled ? 'good' : 'grey' }}">{{ $product->active && $product->pos_enabled ? 'Habilitado no POS' : 'Indisponível' }}</span></div><div class="pad">
@can('catalog.manage')<form class="editForm" method="post" action="{{ route('pos.catalog.save','product') }}">@include('pos.key',['version'=>$product->version])<input type="hidden" name="id" value="{{ $product->id }}">@include('pos.product-fields')<button class="btn mainBtn">Guardar alterações</button></form>
@else<p>{{ $product->code }} · {{ $product->base_unit }} · {{ $product->active ? 'Ativo' : 'Inativo' }}</p>@endcan</div></section>
<section class="panel"><div class="panelTop"><h2>Preço em vigor</h2></div>
<div class="detailList"><div class="keyline"><span>Por {{ $product->base_unit }}</span><strong>{{ $price ? \App\Support\Money::unitDisplay($price->unit_price).' MZN' : 'Por definir' }}</strong></div></div>
@can('prices.change')<div class="pad"><form class="editForm" method="post" action="{{ route('pos.catalog.save','price') }}">@include('pos.key',['version'=>$product->version])<input type="hidden" name="id" value="{{ $product->id }}">
<label for="unit-price">Novo preço por {{ $product->base_unit }} (MZN)<input class="form-control" inputmode="decimal" id="unit-price" name="unit_price" required></label>
<label for="price-reason">Motivo<input class="form-control" id="price-reason" name="reason" minlength="5" maxlength="500" required></label>
<label for="price-password">A sua palavra-passe<input class="form-control" type="password" id="price-password" name="current_password" autocomplete="current-password" required></label>
<button class="btn mainBtn">Definir preço</button><p>Vendas confirmadas conservam o preço original. Pedidos em rascunho exigem revisão.</p></form></div>@endcan
</section></div>
@endsection
