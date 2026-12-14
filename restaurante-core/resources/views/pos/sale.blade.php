@extends('pos.layout')
@section('heading','Venda interna #'.$sale->id)
@section('pos-content')
<div class="row g-4"><section class="col-lg-7"><div class="workspace-card">
<div class="d-flex justify-content-between gap-3"><h2 class="h5">Produtos confirmados</h2><span class="status-pill">{{ $sale->credit() > 0 ? 'Crédito a devolver' : ($sale->balance() === 0 ? 'Liquidada' : 'Por liquidar') }}</span></div>
<p class="small text-secondary">Documento interno de ensaio · Não é fatura nem comprovativo fiscal.</p>
<div class="table-responsive"><table class="table"><thead><tr><th>Produto</th><th>Quantidade</th><th>Total</th></tr></thead><tbody>@foreach($sale->lines as $line)<tr><td>{{ $line->name }}</td><td>{{ \App\Support\Money::quantityDisplay($line->quantity) }} {{ $line->unit }}</td><td class="text-nowrap">{{ \App\Support\Money::display($line->total_cents) }}</td></tr>@endforeach</tbody></table></div>
<dl class="row"><dt class="col-6">Venda original</dt><dd class="col-6 text-end">{{ \App\Support\Money::display($sale->total_cents) }}</dd>
@if($sale->discount_cents > 0)<dt class="col-6">Desconto incluído</dt><dd class="col-6 text-end">{{ \App\Support\Money::display($sale->discount_cents) }}</dd>@endif
<dt class="col-6">Correções comerciais</dt><dd class="col-6 text-end">{{ \App\Support\Money::display($sale->adjusted_cents) }}</dd>
<dt class="col-6">Total após correções</dt><dd class="col-6 text-end">{{ \App\Support\Money::display($sale->netTotal()) }}</dd>
<dt class="col-6">Recebido confirmado</dt><dd class="col-6 text-end">{{ \App\Support\Money::display($sale->paid_cents) }}</dd>
<dt class="col-6">Reembolsado da venda</dt><dd class="col-6 text-end">{{ \App\Support\Money::display($sale->refunded_cents) }}</dd>
<dt class="col-6">Saldo por receber</dt><dd class="col-6 text-end fw-bold">{{ \App\Support\Money::display($sale->balance()) }}</dd>
@if($sale->credit() > 0)<dt class="col-6">Crédito a devolver</dt><dd class="col-6 text-end fw-bold">{{ \App\Support\Money::display($sale->credit()) }}</dd>@endif</dl>
@if($sale->balance() > 0)<p class="small mb-0">A entrega ao balcão exige liquidação. Crédito ainda não está disponível.</p>@endif
</div>
<h2 class="h5 mt-4">Pagamentos</h2>
@forelse($sale->payments as $payment)<section class="workspace-card mb-3">
<div class="d-flex justify-content-between gap-2"><strong>{{ __('pos.'.$payment->method) }} · {{ \App\Support\Money::display($payment->amount_cents) }}</strong><span>{{ __('pos.'.$payment->state) }}</span></div>
@if($payment->method === 'cash')<p class="small mb-0 mt-2">Entregue: {{ \App\Support\Money::display($payment->tendered_cents) }} · <strong>Troco: {{ \App\Support\Money::display($payment->change_cents) }}</strong></p>
@else<p class="small mt-2 mb-0">{{ $payment->account->name }} · Ref. {{ $payment->external_reference }}</p>
@if($payment->state === 'pending' && $canReceive)@can('payments.verify')
<form class="mt-3" method="post" action="{{ route('pos.command','verify') }}">@include('pos.key')<input type="hidden" name="payment_id" value="{{ $payment->id }}">
<label class="form-label small" for="evidence-{{ $payment->id }}">Fonte independente verificada (sem dados bancários secretos)</label><input class="form-control" id="evidence-{{ $payment->id }}" name="evidence" minlength="5" maxlength="300" placeholder="Ex.: recebimento conferido no extrato do comerciante" required>
<label class="form-check mt-2"><input class="form-check-input" type="checkbox" name="verified" value="1" required><span class="form-check-label small">Verifiquei que o restaurante recebeu este montante.</span></label><button class="btn btn-outline-dark mt-2">Confirmar recebimento digital</button></form>@endcan
@elseif($payment->state === 'divergent')<p class="small mt-2 mb-0">Excedente externo não alocado à venda. {{ $payment->refunded_cents === $payment->amount_cents ? 'Resolvido por reembolso integral.' : 'Pode ser devolvido com autorização do gerente.' }}</p>
@elseif($payment->verified_at)<p class="small text-secondary mt-2 mb-0">Verificado em {{ $payment->verified_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }} · {{ $payment->evidence }}</p>@endif
@endif @include('pos.payment-correction')</section>@empty<p class="text-secondary">Sem pagamentos registados.</p>@endforelse
@include('pos.refunds')
</section>
<aside class="col-lg-5"><section class="workspace-card"><h2 class="h5">Receber pagamento</h2>
@if(!$canReceive)<p>Abra uma sessão de caixa neste terminal para receber ou confirmar pagamentos.</p><a href="{{ route('pos.cash') }}">Abrir caixa</a>
@elseif($sale->balance() > 0)
@can('payments.record')
<form method="post" action="{{ route('pos.command','payment') }}" data-payment-form>@include('pos.key',['version'=>$sale->version])<input type="hidden" name="sale_id" value="{{ $sale->id }}">
<label class="form-label" for="method">Meio de pagamento</label><select class="form-select mb-3" id="method" name="method" data-payment-method><option value="cash">Dinheiro</option><option value="mpesa">M-Pesa</option><option value="emola">e-Mola</option><option value="card">Cartão</option></select>
<label class="form-label" for="pay-amount">Montante a aplicar em MZN</label><input class="form-control mb-3" inputmode="decimal" name="amount" id="pay-amount" value="{{ \App\Support\Money::input($sale->balance()) }}" required>
<div data-cash-fields><label class="form-label" for="tendered">Dinheiro entregue em MZN</label><input class="form-control" inputmode="decimal" id="tendered" name="tendered"><p class="small text-secondary mt-2">O troco será calculado a partir do dinheiro entregue e do montante aplicado.</p></div>
<div data-digital-fields><label class="form-label" for="account">Conta recebedora</label><select class="form-select mb-3" id="account" name="account_id"><option value="">Selecione a conta</option>@foreach($accounts as $account)<option value="{{ $account->id }}" data-method="{{ $account->method }}">{{ __('pos.'.$account->method) }} · {{ $account->name }}</option>@endforeach</select>
<label class="form-label" for="external-reference">Referência externa</label><input class="form-control" id="external-reference" name="external_reference" maxlength="100">
<p class="small text-secondary mt-2">O digital fica pendente até o operador confirmar o recebimento. Não introduza número completo de cartão, CVV ou credenciais.</p></div>
<button class="btn btn-dark btn-lg w-100 mt-2">Registar pagamento</button></form>@endcan
@else<p class="mb-0">{{ $sale->credit() > 0 ? 'Existe crédito a devolver. Use o recebimento de origem para registar o reembolso.' : 'Não existe saldo por receber. Novo consumo deve originar outro pedido.' }}</p><a class="btn btn-dark mt-3" href="{{ route('pos.index') }}">Voltar ao balcão</a>@endif
</section>@include('pos.corrections')</aside></div>
@endsection

