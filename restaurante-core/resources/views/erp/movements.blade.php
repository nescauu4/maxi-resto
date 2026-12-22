@extends('erp.layout')
@section('heading','Movimentos de stock')
@section('description','Livro de movimentos com sinal. Nada é editado: as correções são novos movimentos.')
@php($q = fn ($v) => \App\Support\Money::quantityDisplay($v))
@section('erp-content')
<form method="get" class="panel filters row g-2 mb-3">
<div class="col-md-4"><label class="form-label small" for="m-product">Produto</label><select class="form-select" id="m-product" name="product_id"><option value="">Todos</option>@foreach($products as $p)<option value="{{ $p->id }}" @selected(($filters['product_id'] ?? null)==$p->id)>{{ $p->name }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label small" for="m-location">Local</label><select class="form-select" id="m-location" name="location_id"><option value="">Todos</option>@foreach($locations as $l)<option value="{{ $l->id }}" @selected(($filters['location_id'] ?? null)==$l->id)>{{ $l->name }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label small" for="m-kind">Tipo</label><select class="form-select" id="m-kind" name="kind"><option value="">Todos</option>@foreach(\App\Models\StockMovement::KINDS as $k=>$label)<option value="{{ $k }}" @selected(($filters['kind'] ?? null)===$k)>{{ $label }}</option>@endforeach</select></div>
<div class="col-md-2 d-flex align-items-end"><button class="btn basic">Filtrar</button></div></form>
<div class="panel tableBox"><div class="panelTop"><h2>Livro de movimentos</h2></div><table class="table gridTable"><thead><tr><th>Data</th><th>Produto</th><th>Local</th><th>Lote</th><th>Tipo</th><th class="text-end">Quantidade</th><th class="text-end">Custo unit.</th><th>Autor / motivo</th></tr></thead><tbody>
@forelse($movements as $m)<tr><td class="small">{{ $m->created_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }}</td><td>{{ $m->product->name }}</td><td>{{ $m->location->name }}</td><td class="small">{{ $m->lot?->label() ?? 'Sem lote' }}</td>
<td>{{ \App\Models\StockMovement::KINDS[$m->kind] }}</td><td class="text-end {{ str_starts_with($m->quantity,'-') ? 'text-danger' : '' }}">{{ $q($m->quantity) }} {{ $m->product->base_unit }}</td>
<td class="text-end">{{ $m->unit_cost !== null ? \App\Support\Money::unitDisplay($m->unit_cost) : 'Provisório' }}</td><td class="small">{{ $m->actor->name }}@if($m->reason)<br><span class="text-secondary">{{ $m->reason }}</span>@endif</td></tr>
@empty<tr><td colspan="8" class="text-center text-secondary py-5">Ainda não há movimentos.</td></tr>@endforelse
</tbody></table></div><div class="mt-3">{{ $movements->links() }}</div>
@endsection
