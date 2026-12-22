@extends('pos.layout')
@section('heading','Encomenda '.$order->reference())
@section('pos-content')
@php($m = fn ($c) => \App\Support\Money::display($c))
@php($q = fn ($v) => \App\Support\Money::quantityDisplay((string) $v))
<p><strong>{{ $order->customer->name }}</strong> · {{ \App\Models\Quotation::TERMS[$order->payment_terms] }} · {{ \App\Models\B2bOrder::STATES[$order->state] }}@if($order->terms) · <span class="text-secondary">{{ $order->terms }}</span>@endif</p>
<div class="row g-4"><section class="col-lg-7">
<div class="panel pad mb-3"><h2 class="h5">Produtos</h2><div class="tableBox"><table class="table gridTable"><thead><tr><th>Produto</th><th>Encomendado</th><th>Entregue</th><th>Falta</th><th>Preço</th></tr></thead><tbody>
@foreach($order->lines as $l)<tr><td>{{ $l->name }}</td><td>{{ $q($l->quantity) }} {{ $l->unit }}</td><td>{{ $q($l->delivered_quantity) }}</td><td class="fw-semibold">{{ $q($l->remaining()) }}</td><td class="text-nowrap">{{ \App\Support\Money::unitDisplay($l->unit_price) }}</td></tr>@endforeach
</tbody></table></div>
<dl class="row mt-3 mb-0"><dt class="col-7">Valor por entregar</dt><dd class="col-5 text-end">{{ $m($order->remainingCents()) }}</dd><dt class="col-7">Sinal disponível desta encomenda</dt><dd class="col-5 text-end fw-bold">{{ $m($order->availableDeposit()) }}</dd></dl></div>
<section class="panel"><div class="panelTop"><h2>Entregas</h2><span class="flag grey">{{ $order->deliveries->count() }}</span></div><div class="pad">
@forelse($order->deliveries as $d)<div class="delivery"><div class="d-flex justify-content-between gap-2"><strong>Venda <a href="{{ route('pos.sales.show',$d->sale_id) }}">#{{ $d->sale_id }}</a> · {{ $m($d->sale->total_cents) }}</strong><span>{{ \App\Models\B2bDelivery::STATES[$d->state] }}</span></div>
<p class="small mb-0 mt-1">Saldo {{ $m($d->sale->balance()) }}@if($d->sale->credit_due_at) · crédito até {{ $d->sale->credit_due_at->format('d/m/Y') }}@endif @if($d->received_by) · recebido por {{ $d->received_by }}@endif</p>
@if($d->state==='awaiting_payment' && $canReceive)@can('sales.confirm')
@if($d->sale->balance() > 0)<p class="small mt-2 mb-0">Receba o saldo na <a href="{{ route('pos.sales.show',$d->sale_id) }}">página da venda</a>; depois entregue aqui.</p>
@else<form class="mt-2" method="post" action="{{ route('pos.command','b2b-dispatch') }}">@include('pos.key')<input type="hidden" name="delivery_id" value="{{ $d->id }}">
<label class="form-label small" for="recv-{{ $d->id }}">Recebido por</label><input class="form-control" id="recv-{{ $d->id }}" name="received_by" maxlength="120" required>
@include('pos.stock-shortage',['prefix'=>'dispatch-'.$d->id])<button class="btn mainBtn mt-2">Entregar mercadoria</button></form>@endif
@endcan @endif</div>
@empty<p class="text-secondary mb-0">Ainda sem entregas.</p>@endforelse
</div></section>
</section>
<aside class="col-lg-5">
@if(! $canReceive)<section class="panel pad"><p>Abra uma sessão de caixa neste terminal para receber sinais e registar entregas.</p><a href="{{ route('pos.cash') }}">Abrir caixa</a></section>
@elseif($order->isOpen())
@can('sales.confirm')<section class="panel pad mb-3"><h2 class="h5">Registar entrega</h2><p class="small text-secondary">Indique o que sai agora. Gera uma venda ao preço da encomenda; o sinal é aplicado primeiro. @if($order->payment_terms==='credit')O saldo fica a crédito ({{ $order->customer->credit_days }} dias) se couber no limite.@else O saldo tem de ser pago antes de a mercadoria sair.@endif</p>
<form method="post" action="{{ route('pos.command','b2b-deliver') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}">
@foreach($order->lines as $l)@if($l->remaining()->isPositive())<label class="form-label small" for="dq-{{ $l->id }}">{{ $l->name }} (falta {{ $q($l->remaining()) }} {{ $l->unit }})</label><input class="form-control mb-2" id="dq-{{ $l->id }}" name="quantities[{{ $l->id }}]" inputmode="decimal">@endif @endforeach
<label class="form-label small" for="deliver-received">Recebido por (se a mercadoria sair já)</label><input class="form-control" id="deliver-received" name="received_by" maxlength="120">
@include('pos.stock-shortage',['prefix'=>'deliver'])<button class="btn mainBtn w-100 mt-3">Registar entrega</button></form></section>@endcan
@can('payments.record')<section class="panel pad mb-3"><h2 class="h5">Receber sinal</h2><p class="small text-secondary">Fica como crédito do cliente nesta encomenda (não é receita) e é aplicado nas entregas.</p>
<form method="post" action="{{ route('pos.command','b2b-deposit') }}" data-payment-form>@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}">
<label class="form-label" for="dep-method">Meio</label><select class="form-select mb-3" id="dep-method" name="method" data-payment-method><option value="cash">Dinheiro</option><option value="mpesa">M-Pesa</option><option value="emola">e-Mola</option><option value="card">Cartão</option></select>
<label class="form-label" for="dep-amount">Montante em MZN</label><input class="form-control mb-3" id="dep-amount" name="amount" inputmode="decimal" required>
<div data-digital-fields><label class="form-label" for="dep-account">Conta recebedora</label><select class="form-select mb-3" id="dep-account" name="account_id"><option value="">Selecione a conta</option>@foreach($accounts as $account)<option value="{{ $account->id }}" data-method="{{ $account->method }}">{{ __('pos.'.$account->method) }} · {{ $account->name }}</option>@endforeach</select>
<label class="form-label" for="dep-reference">Referência externa</label><input class="form-control" id="dep-reference" name="external_reference" maxlength="100"><p class="small text-secondary mt-2">Fica pendente até ser confirmado.</p></div>
<button class="btn basic w-100 mt-2">Registar sinal</button></form></section>@endcan
@endif
@foreach($order->receipts->where('state','pending') as $r)@if($canReceive)@can('payments.verify')<section class="panel pad mb-3"><strong>Sinal {{ strtoupper($r->method) }} {{ $m($r->amount_cents) }} por confirmar</strong>
<form class="mt-2" method="post" action="{{ route('pos.command','b2b-deposit-verify') }}">@include('pos.key')<input type="hidden" name="receipt_id" value="{{ $r->id }}">
<label class="form-label small" for="dev-{{ $r->id }}">Fonte independente verificada</label><input class="form-control" id="dev-{{ $r->id }}" name="evidence" minlength="5" maxlength="300" required>
<label class="form-check mt-2"><input class="form-check-input" type="checkbox" name="verified" value="1" required><span class="form-check-label small">Verifiquei que o restaurante recebeu este montante.</span></label><button class="btn basic mt-2">Confirmar sinal</button></form></section>@endcan @endif @endforeach
</aside></div>
@endsection
