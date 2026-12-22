@extends('pos.layout')
@section('heading','Saídas de caixa')
@section('pos-content')
@php($m = fn ($c) => \App\Support\Money::display((int) $c))
<p class="text-secondary">Dinheiro que sai pelo caixa: pagamento de despesas e faturas já aprovadas, e devolução de crédito (sinais) a clientes com autorização do gerente. Cada saída fica ligada à sua origem.</p>
@if(! $session)<div class="alert alert-warning">Abra uma sessão de caixa neste terminal para pagar ou devolver dinheiro. <a href="{{ route('pos.cash') }}">Abrir caixa</a></div>@endif
<div class="panel tableBox mb-4"><div class="panelTop"><h2>Contas aprovadas por pagar</h2></div><table class="table gridTable"><thead><tr><th>Ref.</th><th>Beneficiário</th><th>Descrição</th><th>Vencimento</th><th>Saldo</th><th style="width:300px"></th></tr></thead><tbody>
@forelse($obligations as $o)<tr><td>{{ $o->reference() }}</td><td>{{ $o->beneficiary }}</td><td>{{ $o->description }}</td><td class="{{ $o->overdue() ? 'text-danger fw-semibold' : '' }}">{{ $o->due_at?->format('d/m/Y') ?? '—' }}</td><td class="text-nowrap">{{ $m($o->balance()) }}</td>
<td>@if($session)@can('refunds.execute')<form method="post" action="{{ route('pos.command','obligation-pay-cash') }}" class="d-flex gap-2">@include('pos.key',['version'=>$o->version])<input type="hidden" name="id" value="{{ $o->id }}">
<input class="form-control form-control-sm" name="amount" inputmode="decimal" value="{{ \App\Support\Money::input($o->balance()) }}" aria-label="Valor a pagar a {{ $o->beneficiary }}"><button class="btn mainBtn tiny text-nowrap">Pagar em dinheiro</button></form>@endcan @endif</td></tr>
@empty<tr><td colspan="6" class="text-center text-secondary py-4">Não há contas aprovadas por pagar.</td></tr>@endforelse
</tbody></table></div>
@if($payments->isNotEmpty())<section class="panel"><div class="panelTop"><h2>Pagamentos feitos nesta sessão</h2></div><div class="pad">
@foreach($payments as $p)<div class="delivery"><div class="d-flex justify-content-between gap-2"><strong>#{{ $p->id }} · {{ $p->obligation->reference() }} · {{ $p->obligation->beneficiary }} · {{ $m($p->amount_cents) }}</strong><span>{{ $p->state==='voided' ? 'Anulado' : 'Pago' }}</span></div>
@if($p->state==='confirmed')<details class="fold"><summary>Anular (o dinheiro volta ao caixa)</summary><form method="post" action="{{ route('pos.command','obligation-payment-void-cash') }}" class="mt-2">@include('pos.key')<input type="hidden" name="payment_id" value="{{ $p->id }}">
@include('pos.approval',['prefix'=>'pv-'.$p->id,'approvalLabel'=>'gerente','reasonLabel'=>'Motivo da anulação'])<button class="btn dangerBtn tiny mt-2">Anular pagamento</button></form></details>@endif</div>@endforeach</div></section>@endif
<section class="panel mt-4"><div class="panelTop"><h2>Crédito de clientes por usar</h2><span class="flag grey">{{ $credits->count() }}</span></div><div class="pad">
<p class="small text-secondary">Sinais que sobraram de encomendas terminadas ou canceladas. Ficam para a próxima entrega do cliente, ou devolvem-se aqui com autorização do gerente.</p>
@forelse($credits as $r)<div class="delivery"><div class="d-flex justify-content-between gap-2 flex-wrap"><strong>{{ $r->customer->name }} · {{ $m($r->available()) }}</strong><span class="small text-secondary">Sinal #{{ $r->id }}@if($r->order) · {{ $r->order->reference() }}@endif · recebido {{ $r->created_at->timezone('Africa/Maputo')->format('d/m/Y') }}</span></div>
@if($session)@can('refunds.execute')<details class="fold"><summary>Devolver ao cliente</summary>
<form method="post" action="{{ route('pos.command','customer-credit-refund') }}" class="mt-2" data-payment-form>@include('pos.key')<input type="hidden" name="receipt_id" value="{{ $r->id }}">
<div class="row g-3"><div class="col-md-4"><label class="form-label" for="rf-method-{{ $r->id }}">Meio</label><select class="form-select" id="rf-method-{{ $r->id }}" name="method" data-payment-method><option value="cash">Dinheiro</option><option value="mpesa">M-Pesa</option><option value="emola">e-Mola</option><option value="card">Cartão</option></select></div>
<div class="col-md-4"><label class="form-label" for="rf-amount-{{ $r->id }}">Valor (MZN)</label><input class="form-control" id="rf-amount-{{ $r->id }}" name="amount" inputmode="decimal" value="{{ \App\Support\Money::input($r->available()) }}" required></div></div>
<div data-digital-fields class="row g-3 mt-0"><div class="col-md-6"><label class="form-label" for="rf-account-{{ $r->id }}">Conta de saída</label><select class="form-select" id="rf-account-{{ $r->id }}" name="account_id"><option value="">Selecione a conta</option>@foreach($accounts as $a)<option value="{{ $a->id }}" data-method="{{ $a->method }}">{{ __('pos.'.$a->method) }} · {{ $a->name }}</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label" for="rf-ref-{{ $r->id }}">Referência da devolução</label><input class="form-control" id="rf-ref-{{ $r->id }}" name="external_reference" maxlength="100"></div></div>
@include('pos.approval',['prefix'=>'rf-'.$r->id,'approvalLabel'=>'gerente','reasonLabel'=>'Motivo da devolução'])<button class="btn basic mt-2">Devolver crédito</button></form></details>@endcan @endif</div>
@empty<p class="text-secondary mb-0">Nenhum cliente tem crédito por usar.</p>@endforelse
</div></section>
@endsection
