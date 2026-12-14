@if($payment->refunded_cents > 0)
<p class="small mt-2 mb-0">Devolvido deste recebimento: <strong>{{ \App\Support\Money::display($payment->refunded_cents) }}</strong>.</p>
@endif
@if($canReceive)
@if($payment->state === 'pending')
@can('payments.record')
<details class="mt-3"><summary>Rejeitar tentativa sem recebimento</summary>
<form method="post" action="{{ route('pos.command','reject-payment') }}">@include('pos.key',['version'=>$sale->version])
<input type="hidden" name="payment_id" value="{{ $payment->id }}">
<label class="form-check mt-3"><input class="form-check-input" type="checkbox" name="not_received" value="1" required><span class="form-check-label">Foi verificado que este montante não foi recebido. A referência será conservada.</span></label>
@include('pos.approval',['prefix'=>'reject-'.$payment->id])
<button class="btn btn-outline-danger mt-3">Autorizar rejeição</button></form></details>
@endcan
@endif
@php
$paymentReserved = (int)$sale->refunds->where('payment_id',$payment->id)->where('state','pending')->sum('amount_cents');
$saleReserved = (int)$sale->refunds->where('allocated',true)->where('state','pending')->sum('amount_cents');
$refundAvailable = max(0,$payment->amount_cents - $payment->refunded_cents - $paymentReserved);
if($payment->state === 'confirmed') $refundAvailable = min($refundAvailable,max(0,$sale->credit() - $saleReserved));
@endphp
@if(in_array($payment->state,['confirmed','divergent']) && $refundAvailable > 0)
@can('refunds.execute')
<details class="mt-3"><summary>Devolver {{ __('pos.'.$payment->method) }}</summary>
<form method="post" action="{{ route('pos.command','refund') }}">@include('pos.key',['version'=>$sale->version])
<input type="hidden" name="payment_id" value="{{ $payment->id }}">
<p class="small mt-3">Disponível para devolver: {{ \App\Support\Money::display($refundAvailable) }}. O meio e a conta de origem são preservados.</p>
<label class="form-label" for="refund-amount-{{ $payment->id }}">Montante a devolver em MZN</label>
<input class="form-control" id="refund-amount-{{ $payment->id }}" name="amount" inputmode="decimal" value="{{ \App\Support\Money::input($refundAvailable) }}" required>
@if($payment->method === 'cash')
<label class="form-check mt-3"><input class="form-check-input" type="checkbox" name="cash_handed" value="1" required><span class="form-check-label">Confirmo a entrega deste dinheiro ao cliente nesta operação.</span></label>
@else<p class="small text-secondary mt-2">Esta autorização reserva o montante. Registe a saída efetiva e a referência no passo seguinte.</p>@endif
@include('pos.approval',['prefix'=>'refund-'.$payment->id])
<button class="btn btn-outline-danger mt-3">{{ $payment->method === 'cash' ? 'Autorizar e registar saída de dinheiro' : 'Autorizar reembolso digital' }}</button>
</form></details>
@endcan
@endif
@endif

