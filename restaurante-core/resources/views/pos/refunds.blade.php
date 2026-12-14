@if($sale->refunds->isNotEmpty())
<h2 class="h5 mt-4">Reembolsos</h2>
@foreach($sale->refunds as $refund)
<section class="workspace-card mb-3">
<h3 class="h6">Reembolso #{{ $refund->id }} · {{ __('pos.'.$refund->method) }} · {{ \App\Support\Money::display($refund->amount_cents) }}</h3>
<p class="small">{{ __('pos.'.$refund->state) }} · Recebimento #{{ $refund->payment_id }} · {{ $refund->reason }}</p>
@if($refund->state === 'confirmed')
<p class="small mb-0">Saída confirmada em {{ $refund->confirmed_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }}. {{ $refund->external_reference ? 'Ref. '.$refund->external_reference : '' }} {{ $refund->evidence }}</p>
@elseif($refund->state === 'pending' && $canReceive)
@can('refunds.execute')
@can('payments.verify')
<form method="post" action="{{ route('pos.command','confirm-refund') }}">@include('pos.key')
<input type="hidden" name="refund_id" value="{{ $refund->id }}">
<label class="form-label" for="refund-ref-{{ $refund->id }}">Referência da saída digital</label><input class="form-control mb-3" id="refund-ref-{{ $refund->id }}" name="external_reference" maxlength="100" required>
<label class="form-label" for="refund-proof-{{ $refund->id }}">Evidência de devolução verificada</label><input class="form-control" id="refund-proof-{{ $refund->id }}" name="evidence" minlength="5" maxlength="300" required>
<label class="form-check mt-3"><input class="form-check-input" type="checkbox" name="sent" value="1" required><span class="form-check-label">Confirmei que o cliente recebeu este reembolso.</span></label>
<button class="btn btn-dark mt-3">Confirmar saída digital</button>
</form>@endcan
<details class="mt-3"><summary>Nova autorização para este reembolso</summary>
<p class="small mt-2">Use se a competência do aprovador anterior deixou de ser válida. O montante e a origem são mantidos.</p>
<form method="post" action="{{ route('pos.command','reauthorize-refund') }}">@include('pos.key')<input type="hidden" name="refund_id" value="{{ $refund->id }}">
@include('pos.approval',['prefix'=>'reauthorize-'.$refund->id])<button class="btn btn-outline-dark mt-3">Reautorizar reembolso</button></form></details>
<details class="mt-3"><summary>Anular pedido sem saída de dinheiro</summary>
<form method="post" action="{{ route('pos.command','void-refund') }}">@include('pos.key')<input type="hidden" name="refund_id" value="{{ $refund->id }}">
<label class="form-check mt-3"><input class="form-check-input" type="checkbox" name="not_sent" value="1" required><span class="form-check-label">A saída não ocorreu e não existe transferência em processamento. O gerente verificou este estado.</span></label>
@include('pos.approval',['prefix'=>'void-'.$refund->id])<button class="btn btn-outline-danger mt-3">Autorizar anulação do pedido</button>
</form></details>@endcan
@endif
</section>
@endforeach
@endif

