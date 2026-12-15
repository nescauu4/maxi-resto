@extends('erp.layout')
@section('heading','Encomenda '.$order->reference())
@section('description',$order->customer->name.' · '.\App\Models\Quotation::TERMS[$order->payment_terms].' · da cotação '.$order->quotation->reference())
@section('actions')<a class="btn btn-outline-dark" href="{{ route('erp.b2b') }}">B2B</a>@endsection
@section('erp-content')
@php($m = fn ($c) => \App\Support\Money::display($c))
@php($q = fn ($v) => \App\Support\Money::quantityDisplay((string) $v))
<p><span class="status-pill {{ $order->state==='completed'?'status-active':'' }}">{{ \App\Models\B2bOrder::STATES[$order->state] }}</span>
@if($order->expected_at)<span class="small text-secondary"> · previsão {{ $order->expected_at->format('d/m/Y') }}</span>@endif @if($order->close_reason)<span class="small text-secondary"> · {{ $order->close_reason }}</span>@endif</p>
<div class="row g-3 mb-3">
<div class="col-md-4"><div class="metric-card"><span>Valor da encomenda</span><strong>{{ $m($order->total_cents) }}</strong><small>Por entregar: {{ $m($order->remainingCents()) }}</small></div></div>
<div class="col-md-4"><div class="metric-card"><span>Sinal disponível</span><strong>{{ $m($order->availableDeposit()) }}</strong><small>Recebido e ainda não alocado; alocado nas entregas</small></div></div>
<div class="col-md-4"><div class="metric-card"><span>Entregas</span><strong>{{ $order->deliveries->count() }}</strong><small>Vendas e entregas feitas no POS</small></div></div>
</div>
<p class="small text-secondary">Só se gera produção para produtos com «Controla stock» e receita em vigor; o resto prepara-se como uma venda normal.</p>
<div class="table-responsive list-panel mb-3"><table class="table align-middle mb-0"><thead><tr><th>Produto</th><th>Encomendado</th><th>Entregue</th><th>Cancelado</th><th>Falta</th><th>Produção</th><th></th></tr></thead><tbody>
@foreach($order->lines as $l)<tr><td>{{ $l->name }}<br><small class="text-secondary">{{ \App\Support\Money::unitDisplay($l->unit_price) }} MZN/{{ $l->unit }}</small></td><td>{{ $q($l->quantity) }}</td><td>{{ $q($l->delivered_quantity) }}</td><td>{{ $q($l->cancelled_quantity) }}</td><td class="fw-semibold">{{ $q($l->remaining()) }}</td>
<td class="small">@forelse($l->productionOrders as $p)<a href="{{ route('erp.production.show',$p->id) }}">{{ $p->reference() }}</a> {{ $q($p->planned_quantity) }} · {{ \App\Models\ProductionOrder::STATES[$p->state] }}<br>@empty<span class="text-secondary">—</span>@endforelse</td>
<td>@can('production.manage')@if($order->isOpen() && in_array($l->product_id, $producible, true) && $l->remaining()->minus($l->planned())->isPositive())
<form method="post" action="{{ route('erp.command','b2b-produce') }}" class="d-flex gap-1">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="line_id" value="{{ $l->id }}">
<select class="form-select form-select-sm" name="location_id" aria-label="Local de produção">@foreach($locations as $loc)<option value="{{ $loc->id }}">{{ $loc->name }}</option>@endforeach</select><button class="btn btn-outline-dark btn-sm text-nowrap">Produzir {{ $q($l->remaining()->minus($l->planned())) }}</button></form>@endif @endcan</td></tr>@endforeach
</tbody></table></div>
<div class="row g-3">
<div class="col-lg-6"><section class="workspace-card h-100"><h2 class="h5">Sinais e adiantamentos</h2>
<ul class="small mb-0">@forelse($order->receipts as $r)<li>{{ $r->created_at->timezone('Africa/Maputo')->format('d/m H:i') }} · {{ strtoupper($r->method) }} {{ $m($r->amount_cents) }} · {{ $r->state==='pending' ? 'por confirmar' : 'alocado '.$m($r->allocated_cents) }}</li>@empty<li class="text-secondary">Sem sinal. Recebe-se no POS → B2B.</li>@endforelse</ul></section></div>
<div class="col-lg-6"><section class="workspace-card h-100"><h2 class="h5">Entregas</h2>
<ul class="small mb-0">@forelse($order->deliveries as $d)<li>Venda #{{ $d->sale_id }} · {{ $m($d->sale->total_cents) }} · {{ \App\Models\B2bDelivery::STATES[$d->state] }}@if($d->received_by) · recebido por {{ $d->received_by }}@endif @if($d->sale->credit_due_at) · crédito até {{ $d->sale->credit_due_at->format('d/m/Y') }}@endif · saldo {{ $m($d->sale->balance()) }}</li>@empty<li class="text-secondary">Ainda sem entregas.</li>@endforelse</ul></section></div>
</div>
@if($order->isOpen())
<section class="workspace-card mt-3"><h2 class="h5">Cancelar o remanescente</h2><p class="small text-secondary">Cancela só o que ainda não foi entregue. O sinal não alocado fica como crédito do cliente (usado nas próximas entregas) até ser decidido outro destino. Produção já feita fica em stock.</p>
<form method="post" action="{{ route('erp.command','b2b-cancel') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}">
@include('erp.approval',['prefix'=>'cancel','reasonLabel'=>'Motivo do cancelamento'])<button class="btn btn-outline-danger mt-3">Cancelar remanescente</button></form></section>
@endif
@endsection
