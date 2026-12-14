@extends('erp.layout')
@section('heading','Compras')
@section('description','Pedido → aprovação do gerente → receção integral. A aprovação não faz entrar stock.')
@section('actions')@can('purchases.manage')<a class="btn btn-dark" href="{{ route('erp.purchases.create') }}">Nova compra</a>@endcan @endsection
@section('erp-content')
<form method="get" class="filter-bar row g-2 mb-3"><div class="col-md-6"><label class="form-label small" for="p-state">Estado</label><select class="form-select" id="p-state" name="state"><option value="">Todos</option>@foreach(\App\Models\PurchaseOrder::STATES as $k=>$label)<option value="{{ $k }}" @selected(($filters['state'] ?? null)===$k)>{{ $label }}</option>@endforeach</select></div><div class="col-md-2 d-flex align-items-end"><button class="btn btn-outline-dark">Filtrar</button></div></form>
<div class="table-responsive list-panel"><table class="table align-middle mb-0"><thead><tr><th>Compra</th><th>Fornecedor</th><th>Destino</th><th>Previsão</th><th class="text-end">Total</th><th>Estado</th><th></th></tr></thead><tbody>
@forelse($purchases as $purchase)<tr><td>{{ $purchase->reference() }} · rev. {{ $purchase->revision }}</td><td>{{ $purchase->supplier->name }}</td><td>{{ $purchase->location->name }}</td><td>{{ $purchase->expected_at?->format('d/m/Y') ?? '—' }}</td>
<td class="text-end">{{ \App\Support\Money::display($purchase->total_cents) }}</td><td><span class="status-pill {{ $purchase->state==='received'?'status-active':'' }}">{{ \App\Models\PurchaseOrder::STATES[$purchase->state] }}</span>@if($purchase->divergent())<br><span class="small text-danger">Divergência por resolver</span>@endif</td>
<td class="text-end"><a class="btn btn-outline-dark btn-sm" href="{{ route('erp.purchases.show',$purchase->id) }}">Abrir</a></td></tr>
@empty<tr><td colspan="7" class="text-center text-secondary py-5">Ainda não há compras.</td></tr>@endforelse
</tbody></table></div><div class="mt-3">{{ $purchases->links() }}</div>
@endsection
