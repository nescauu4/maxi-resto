@extends('erp.layout')
@section('heading','Contagens físicas')
@section('description','Contagem às cegas por local; as diferenças só alteram o stock depois da aprovação do gerente.')
@section('erp-content')
<div class="table-responsive list-panel mb-4"><table class="table align-middle mb-0"><thead><tr><th>N.º</th><th>Local / âmbito</th><th>Corte</th><th>Estado</th><th></th></tr></thead><tbody>
@forelse($counts as $count)<tr><td>{{ $count->id }}</td><td>{{ $count->location->name }} · {{ $count->product?->name ?? 'todos os produtos' }}</td><td>{{ $count->cutoff_at->format('d/m/Y H:i') }}</td>
<td><span class="status-pill {{ $count->state==='approved'?'status-active':'' }}">{{ \App\Models\StockCount::STATES[$count->state] }}</span></td><td class="text-end"><a class="btn btn-outline-dark btn-sm" href="{{ route('erp.counts.show',$count->id) }}">Abrir</a></td></tr>
@empty<tr><td colspan="5" class="text-center text-secondary py-5">Ainda não há contagens.</td></tr>@endforelse
</tbody></table></div>{{ $counts->links() }}
@can('stock.count')
<section class="workspace-card"><h2 class="h5">Iniciar contagem</h2><p class="small text-secondary">A partir do corte, os movimentos do âmbito ficam bloqueados (receções, transferências, ajustes) até a contagem ser aprovada ou cancelada. Faça-a numa janela curta.</p>
<form method="post" action="{{ route('erp.command','count-start') }}">@include('pos.key')
<div class="row g-3"><div class="col-md-6"><label class="form-label" for="c-location">Local</label><select class="form-select" id="c-location" name="location_id" required>@foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label" for="c-product">Âmbito</label><select class="form-select" id="c-product" name="product_id"><option value="">Todos os produtos do local</option>@foreach($products as $p)<option value="{{ $p->id }}">Só {{ $p->name }}</option>@endforeach</select></div></div>
<button class="btn btn-dark mt-3">Iniciar contagem</button></form></section>
@endcan
@endsection
