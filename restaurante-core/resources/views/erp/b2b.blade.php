@extends('erp.layout')
@section('heading','B2B · cotações e encomendas')
@section('description','A cotação fixa preços, condições e validade. Aceite uma vez, gera a encomenda; a produção e as entregas são ações explícitas.')
@section('erp-content')
@php($m = fn ($c) => \App\Support\Money::display($c))
<h2 class="h5">Encomendas</h2>
<div class="table-responsive list-panel mb-2"><table class="table align-middle mb-0"><thead><tr><th>Encomenda</th><th>Cliente</th><th>Valor</th><th>Pagamento</th><th>Previsão</th><th>Estado</th><th></th></tr></thead><tbody>
@forelse($orders as $o)<tr><td>{{ $o->reference() }}</td><td>{{ $o->customer->name }}</td><td>{{ $m($o->total_cents) }}</td><td>{{ \App\Models\Quotation::TERMS[$o->payment_terms] }}</td><td>{{ $o->expected_at?->format('d/m/Y') ?? '—' }}</td>
<td><span class="status-pill {{ $o->state==='completed'?'status-active':'' }}">{{ \App\Models\B2bOrder::STATES[$o->state] }}</span></td><td class="text-end"><a class="btn btn-outline-dark btn-sm" href="{{ route('erp.orders.show',$o->id) }}">Abrir</a></td></tr>
@empty<tr><td colspan="7" class="text-center text-secondary py-4">Ainda não há encomendas.</td></tr>@endforelse
</tbody></table></div>{{ $orders->links() }}
<h2 class="h5 mt-4">Cotações</h2>
<div class="table-responsive list-panel mb-2"><table class="table align-middle mb-0"><thead><tr><th>Cotação</th><th>Cliente</th><th>Valor</th><th>Validade</th><th>Estado</th><th></th></tr></thead><tbody>
@forelse($quotations as $q)<tr><td>{{ $q->reference() }}</td><td>{{ $q->customer->name }}</td><td>{{ $m($q->total_cents) }}</td><td>{{ $q->valid_until?->format('d/m/Y') ?? '—' }}</td>
<td><span class="status-pill {{ $q->state==='accepted'?'status-active':'' }}">{{ $q->displayState() }}</span></td><td class="text-end"><a class="btn btn-outline-dark btn-sm" href="{{ route('erp.quotations.show',$q->id) }}">Abrir</a></td></tr>
@empty<tr><td colspan="6" class="text-center text-secondary py-4">Ainda não há cotações.</td></tr>@endforelse
</tbody></table></div>{{ $quotations->links() }}
<section class="workspace-card mt-4" id="nova-cotacao"><h2 class="h5">Nova cotação</h2>
@if($customers->isEmpty())<div class="alert alert-warning mb-0">Registe primeiro o cliente em <a href="{{ route('erp.customers') }}">Clientes</a>.</div>@else
<form method="post" action="{{ route('erp.command','quotation-save') }}">@include('pos.key')
<label class="form-label" for="q-customer">Cliente</label><select class="form-select" id="q-customer" name="customer_id" required>@foreach($customers as $c)<option value="{{ $c->id }}" @selected(old('customer_id', request('cliente'))==$c->id)>{{ $c->name }} ({{ $c->code }}){{ $c->creditEnabled() ? ' · crédito' : '' }}</option>@endforeach</select>
@include('erp.quotation-fields',['quotation'=>null])
<button class="btn btn-dark mt-3">Guardar rascunho</button></form>@endif</section>
@endsection
