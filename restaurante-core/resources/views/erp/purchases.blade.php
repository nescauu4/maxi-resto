@extends('erp.layout')
@section('heading','Compras')
@section('description','Pedido → aprovação do gerente → receção integral. A aprovação não faz entrar stock.')
@section('actions')@can('purchases.manage')<a class="btn mainBtn" href="{{ route('erp.purchases.create') }}">@include('ui.icon', ['name' => 'Plus'])Nova compra</a>@endcan @endsection
@section('erp-content')
<form method="get" class="panel filters row g-2 mb-3"><div class="col-md-6"><label class="form-label small" for="p-state">Estado</label><select class="form-select" id="p-state" name="state"><option value="">Todos</option>@foreach(\App\Models\PurchaseOrder::STATES as $k=>$label)<option value="{{ $k }}" @selected(($filters['state'] ?? null)===$k)>{{ $label }}</option>@endforeach</select></div><div class="col-md-2 d-flex align-items-end"><button class="btn basic">Filtrar</button></div></form>
<div class="panel tableBox"><div class="panelTop"><h2>Lista de compras</h2>@can('purchases.manage')<a class="btn linkBtn" href="{{ route('erp.suppliers') }}">Fornecedores @include('ui.icon', ['name' => 'ArrowRight'])</a>@endcan</div><table class="table gridTable"><thead><tr><th>Compra</th><th>Fornecedor</th><th>Destino</th><th>Previsão</th><th class="text-end">Total</th><th>Estado</th><th></th></tr></thead><tbody>
@forelse($purchases as $purchase)<tr><td><a class="rowLink" href="{{ route('erp.purchases.show',$purchase->id) }}">{{ $purchase->reference() }} · rev. {{ $purchase->revision }}</a></td><td>{{ $purchase->supplier->name }}</td><td>{{ $purchase->location->name }}</td><td>{{ $purchase->expected_at?->format('d/m/Y') ?? '—' }}</td>
<td class="text-end">{{ \App\Support\Money::display($purchase->total_cents) }}</td><td><x-state :is="$purchase->state" :done="'received'">{{ \App\Models\PurchaseOrder::STATES[$purchase->state] }}</x-state>@if($purchase->divergent())<br><span class="small text-danger">Divergência por resolver</span>@endif</td>
<td class="text-end"><a class="rowGo" href="{{ route('erp.purchases.show',$purchase->id) }}" aria-label="Abrir {{ $purchase->reference() }} · rev. {{ $purchase->revision }}">@include('ui.icon', ['name' => 'ChevronRight'])</a></td></tr>
@empty<tr><td colspan="7" class="text-center text-secondary py-5">Ainda não há compras.</td></tr>@endforelse
</tbody></table></div><div class="mt-3">{{ $purchases->links() }}</div>
@endsection
