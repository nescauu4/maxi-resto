@extends('erp.layout')
@section('heading',$customer->name)
@section('description',\App\Models\Customer::KINDS[$customer->kind].' · '.$customer->code.($customer->tax_id ? ' · NUIT '.$customer->tax_id : ''))
@section('actions')<a class="btn basic" href="{{ route('erp.customers') }}">Todos os clientes</a>@endsection
@section('erp-content')
@php($m = fn ($c) => \App\Support\Money::display($c))
<div class="row g-3 mb-4">
<div class="col-md-4"><div class="metric-card"><span>Limite de crédito</span><strong>{{ $customer->creditEnabled() ? $m($customer->credit_limit_cents) : 'Sem crédito' }}</strong><small>{{ $customer->creditEnabled() ? $customer->credit_days.' dias · aprovado por '.$customer->creditApprover?->name : 'Encomendas só com pagamento antes da entrega' }}</small></div></div>
<div class="col-md-4"><div class="metric-card"><span>Exposição de crédito</span><strong>{{ $m($exposure) }}</strong><small>Saldos de vendas a crédito + encomendas a crédito por entregar, menos sinais</small></div></div>
<div class="col-md-4"><div class="metric-card"><span>Crédito do cliente (sinais livres)</span><strong>{{ $m($customer->receipts->filter(fn ($r) => ! $r->order || ! $r->order->isOpen())->sum(fn ($r) => $r->available())) }}</strong><small>Recebido e ainda não alocado a uma venda; não é receita</small></div></div>
</div>
@if($creditSales->isNotEmpty())<section class="panel pad mb-3"><h2 class="h5">Vendas a crédito por receber</h2><table class="table gridTable"><thead><tr><th>Venda</th><th>Vencimento</th><th>Saldo</th></tr></thead><tbody>
@foreach($creditSales as $s)<tr class="{{ \App\Support\LocalDate::past($s->credit_due_at) ? 'table-danger' : '' }}"><td>#{{ $s->id }}</td><td>{{ $s->credit_due_at->format('d/m/Y') }}{{ \App\Support\LocalDate::past($s->credit_due_at) ? ' · vencida' : '' }}</td><td>{{ $m($s->balance()) }}</td></tr>@endforeach</tbody></table></section>@endif
<section class="panel pad mb-3"><h2 class="h5">Cotações e encomendas</h2>
<ul class="mb-0">@foreach($quotations as $q)<li>@can('b2b.manage')<a href="{{ route('erp.quotations.show',$q->id) }}">{{ $q->reference() }}</a>@else{{ $q->reference() }}@endcan · {{ $q->displayState() }} · {{ $m($q->total_cents) }}</li>@endforeach
@foreach($customer->orders as $o)<li>@can('b2b.manage')<a href="{{ route('erp.orders.show',$o->id) }}">{{ $o->reference() }}</a>@else{{ $o->reference() }}@endcan · {{ \App\Models\B2bOrder::STATES[$o->state] }} · {{ $m($o->total_cents) }}</li>@endforeach
@if($quotations->isEmpty() && $customer->orders->isEmpty())<li class="text-secondary">Sem cotações.</li>@endif</ul>
@can('b2b.manage')<a class="btn basic tiny mt-2" href="{{ route('erp.b2b',['cliente'=>$customer->id]) }}#nova-cotacao">Nova cotação</a>@endcan</section>
<div class="row g-3">
@can('customers.manage')<div class="col-lg-7"><section class="panel pad h-100"><h2 class="h5">Dados do cliente</h2>
<form method="post" action="{{ route('erp.command','customer') }}">@include('pos.key',['version'=>$customer->version])<input type="hidden" name="id" value="{{ $customer->id }}">@include('erp.customer-fields')<button class="btn mainBtn mt-3">Guardar</button></form></section></div>@endcan
@can('credit.approve')<div class="col-lg-5"><section class="panel pad h-100"><h2 class="h5">Crédito</h2><p class="small text-secondary">Limite em MZN e prazo por venda. Desativar não altera vendas já feitas: bloqueia novos compromissos.</p>
<form method="post" action="{{ route('erp.command','customer-credit') }}">@include('pos.key',['version'=>$customer->version])<input type="hidden" name="id" value="{{ $customer->id }}">
<label class="form-check mb-2"><input type="hidden" name="enabled" value="0"><input class="form-check-input" type="checkbox" name="enabled" value="1" @checked($customer->creditEnabled())> <span class="form-check-label">Crédito autorizado</span></label>
<div class="row g-3"><div class="col-6"><label class="form-label" for="cr-limit">Limite (MZN)</label><input class="form-control" id="cr-limit" name="credit_limit" inputmode="decimal" value="{{ $customer->credit_limit_cents ? \App\Support\Money::input($customer->credit_limit_cents) : '' }}"></div>
<div class="col-6"><label class="form-label" for="cr-days">Prazo (dias)</label><input class="form-control" id="cr-days" name="credit_days" inputmode="numeric" value="{{ $customer->credit_days }}"></div>
@include('erp.password',['prefix'=>'credit'])</div><button class="btn mainBtn mt-3">Registar crédito</button></form></section></div>@endcan
</div>
@endsection
