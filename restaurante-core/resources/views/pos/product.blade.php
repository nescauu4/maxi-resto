@extends('pos.layout')
@section('heading',$product->name)
@section('pos-content')
<div class="row g-4"><div class="col-lg-8"><section class="workspace-card"><h2 class="h5">Dados do produto</h2>
@can('catalog.manage')<form method="post" action="{{ route('pos.catalog.save','product') }}">@include('pos.key',['version'=>$product->version])<input type="hidden" name="id" value="{{ $product->id }}">@include('pos.product-fields')<button class="btn btn-dark mt-3">Guardar alterações</button></form>
@else<p>{{ $product->code }} · {{ $product->base_unit }} · {{ $product->active ? 'Ativo' : 'Inativo' }}</p>@endcan</section></div>
<div class="col-lg-4"><section class="workspace-card"><h2 class="h5">Preço em vigor</h2><p>{{ $price?->unit_price ?? 'Por definir' }} MZN</p>
@can('prices.change')<form method="post" action="{{ route('pos.catalog.save','price') }}">@include('pos.key',['version'=>$product->version])<input type="hidden" name="id" value="{{ $product->id }}">
<label class="form-label" for="unit-price">Novo preço por {{ $product->base_unit }}</label><input class="form-control mb-3" inputmode="decimal" id="unit-price" name="unit_price" required>
<label class="form-label" for="price-reason">Motivo</label><input class="form-control mb-3" id="price-reason" name="reason" minlength="5" maxlength="500" required>
<label class="form-label" for="price-password">A sua palavra-passe</label><input class="form-control" type="password" id="price-password" name="current_password" autocomplete="current-password" required>
<button class="btn btn-dark mt-3">Definir preço</button><p class="small text-secondary mt-2 mb-0">Vendas confirmadas conservam o preço original. Pedidos em rascunho exigem revisão.</p></form>@endcan
</section></div></div>
@endsection

