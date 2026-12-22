@extends('erp.layout')
@section('heading','Produção para stock')
@section('description','Planear não mexe no stock. Cada parcela confirmada consome os ingredientes uma vez; a parcela concluída entra num lote de produção.')
@section('actions')
<button type="button" class="btn mainBtn" data-open="nova-producao">@include('ui.icon', ['name' => 'Plus'])Planear produção</button>
@endsection
@section('erp-content')
<div class="panel tableBox mb-3"><div class="panelTop"><h2>Ordens de produção</h2></div><table class="table gridTable"><thead><tr><th>Ordem</th><th>Produto</th><th>Planeado</th><th>Local</th><th>Estado</th><th></th></tr></thead><tbody>
@forelse($orders as $o)<tr><td><a class="rowLink" href="{{ route('erp.production.show',$o->id) }}">{{ $o->reference() }}</a></td><td>{{ $o->product->name }}</td><td>{{ \App\Support\Money::quantityDisplay($o->planned_quantity) }} {{ $o->product->base_unit }}</td><td>{{ $o->location->name }}</td>
<td><x-state :is="$o->state" :done="'completed'">{{ \App\Models\ProductionOrder::STATES[$o->state] }}</x-state></td><td class="text-end"><a class="rowGo" href="{{ route('erp.production.show',$o->id) }}" aria-label="Abrir {{ $o->reference() }}">@include('ui.icon', ['name' => 'ChevronRight'])</a></td></tr>
@empty<tr><td colspan="6" class="text-center text-secondary py-5">Ainda não há ordens de produção.</td></tr>@endforelse
</tbody></table></div>{{ $orders->links() }}
<x-drawer id="nova-producao" title="Planear produção">
@if($products->isEmpty())<div class="alert alert-warning mb-0">Só se produz para stock um produto com «Controla stock» e receita em vigor (ERP → Receitas).</div>@else
<form method="post" action="{{ route('erp.command','production-plan') }}">@include('pos.key')
<div class="row g-3"><div class="col-md-5"><label class="form-label" for="p-product">Produto</label><select class="form-select" id="p-product" name="product_id" required>@foreach($products as $p)<option value="{{ $p->id }}" @selected(old('product_id')==$p->id)>{{ $p->name }} ({{ $p->base_unit }})</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label" for="p-location">Local (consumo e entrada)</label><select class="form-select" id="p-location" name="location_id" required>@foreach($locations as $l)<option value="{{ $l->id }}" @selected(old('location_id')==$l->id)>{{ $l->name }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label" for="p-qty">Quantidade</label><input class="form-control" id="p-qty" name="planned_quantity" inputmode="decimal" required value="{{ old('planned_quantity') }}"></div>
<div class="col-12"><label class="form-label" for="p-notes">Notas</label><input class="form-control" id="p-notes" name="notes" maxlength="500" value="{{ old('notes') }}"></div></div>
<button class="btn mainBtn mt-3">Planear</button></form>@endif</x-drawer>
@endsection
