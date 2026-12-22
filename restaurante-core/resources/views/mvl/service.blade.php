@extends('mvl.layout')
@section('heading', $account->label())
@section('back', route('mvl.index'))
@section('mvl-content')
@php($open = $account->state === 'open')
@php($unsentItems = $account->items->filter(fn ($item) => $item->unsent()->isPositive()))
<div data-mvl-live data-url="{{ route('mvl.tables.live', $account->id) }}">@include('mvl.live')</div>
@if($open)
@if($unsentItems->isNotEmpty())
<form class="panel" method="post" action="{{ route('mvl.command', 'table-send') }}" data-mvl-form>@include('pos.key', ['version' => $account->version])
<input type="hidden" name="account_id" value="{{ $account->id }}">
<div class="panelTop"><h2>Enviar para a cozinha</h2></div><div class="pad"><div class="editForm">
@foreach($unsentItems as $item)
<label class="amountRow" for="send-{{ $item->id }}"><span>{{ $item->name }}<small>até {{ \App\Support\Money::quantityDisplay((string) $item->unsent()) }} {{ $item->unit }}</small></span><input class="form-control" id="send-{{ $item->id }}" name="quantities[{{ $item->id }}]" inputmode="decimal" value="{{ \App\Support\Money::quantityInput((string) $item->unsent()) }}"></label>
@endforeach
<button class="btn mainBtn">@include('ui.icon', ['name' => 'Send'])Enviar para a cozinha</button></div></div></form>
@endif

<section class="panel" aria-labelledby="add-title"><div class="panelTop"><h2 id="add-title">Adicionar produto</h2></div>
@include('pos.category-tabs')
<div class="phoneItems">
@forelse($products as $product)
@php($price = $prices[$product->id])
<form class="phoneItem hue{{ \App\Support\CategoryStyle::hue($product->category) }}" method="post" action="{{ route('mvl.command', 'table-item') }}" data-pos-product="{{ mb_strtolower($product->name.' '.$product->code.' '.$product->category->name) }}" data-category="{{ $product->category_id }}" data-mvl-form>
@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}"><input type="hidden" name="product_id" value="{{ $product->id }}">
<div class="phoneItemTop">@include('ui.icon', ['name' => \App\Support\CategoryStyle::icon($product->category), 'size' => 22])<b>{{ $product->name }}</b><small>{{ $price ? \App\Support\Money::unitDisplay($price->unit_price).' MZN' : 'Sem preço' }}</small></div>
@if($price)
<div class="phoneItemFields"><label class="visually-hidden" for="q-{{ $product->id }}">Quantidade de {{ $product->name }}</label><input class="form-control" id="q-{{ $product->id }}" name="quantity" inputmode="decimal" value="1" required>
<label class="visually-hidden" for="n-{{ $product->id }}">Observação para {{ $product->name }}</label><input class="form-control" id="n-{{ $product->id }}" name="note" maxlength="300" placeholder="Observação (opcional)">
<button class="btn mainBtn" aria-label="Adicionar {{ $product->name }}">@include('ui.icon', ['name' => 'Plus'])</button></div>
@endif
</form>
@empty<p class="none">Sem produtos ativos no catálogo.</p>@endforelse
<section class="noContent" data-filter-empty hidden>@include('ui.icon', ['name' => 'PackageOpen', 'size' => 44])<h3>Sem produtos</h3><p>Tente outra pesquisa.</p></section>
</div></section>

<section class="panel"><div class="panelTop"><h2>@include('ui.icon', ['name' => 'Settings2'])Juntar mesa ou cancelar item</h2></div><div class="pad">
@if($freeTables->isNotEmpty())
<form class="inline" method="post" action="{{ route('mvl.command', 'table-add') }}" data-mvl-form>@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<label class="visually-hidden" for="join-table">Mesa a juntar</label><select class="form-select" id="join-table" name="table_id">@foreach($freeTables as $table)<option value="{{ $table->id }}">{{ $table->name }}</option>@endforeach</select>
<button class="btn basic">Juntar mesa</button></form>
@endif
@php($cancellable = $account->items->filter(fn ($item) => $item->remaining()->isPositive()))
@if($cancellable->isNotEmpty())
<details class="fold"><summary>@include('ui.icon', ['name' => 'Trash2'])Cancelar item</summary>
<form class="editForm" method="post" action="{{ route('mvl.command', 'table-cancel-item') }}" data-mvl-form>@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<p>Cancelar exige o gerente presente, com o próprio acesso (PG-08).</p>
<label for="cancel-item">Item<select class="form-select" id="cancel-item" name="item_id">@foreach($cancellable as $item)<option value="{{ $item->id }}">{{ $item->name }} (até {{ \App\Support\Money::quantityDisplay((string) $item->remaining()) }})</option>@endforeach</select></label>
<label for="cancel-quantity">Quantidade<input class="form-control" id="cancel-quantity" name="quantity" inputmode="decimal" required></label>
<label for="cancel-state">Já foi usado?<select class="form-select" id="cancel-state" name="physical_state"><option value="not_used">Ainda não usado</option><option value="used">Já usado</option></select></label>
<label for="cancel-destination">Destino (se já usado)<input class="form-control" id="cancel-destination" name="destination" maxlength="300"></label>
@include('pos.approval', ['prefix' => 'cancel', 'reasonLabel' => 'Motivo do cancelamento'])
<button class="btn dangerBtn w-100">Autorizar cancelamento</button></form></details>
@endif
</div></section>
<form class="phoneBar" method="post" action="{{ route('mvl.command', 'bill-request') }}" data-mvl-form>@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<button class="btn payNow">@include('ui.icon', ['name' => 'ReceiptText']){{ $account->billPending() ? 'Conta já pedida ao caixa' : 'Pedir a conta ao caixa' }}</button><small class="fine">O garçom não recebe pagamentos: pede a conta e o caixa cobra.</small></form>
@endif
@endsection
