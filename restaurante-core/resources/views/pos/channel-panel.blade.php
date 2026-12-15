{{-- Takeaway/delivery order panel (POS-07): customer data, state and the next action. --}}
@php($stage = $account->stage())
@php($fulfilledAt = $account->fulfilled_at?->timezone('Africa/Maputo')->format('d/m H:i'))
<dl class="audit-values mt-3 mb-0" data-channel-panel>
<dt>Cliente</dt><dd>{{ $account->customer_name }}@if($account->contact) · {{ $account->contact }}@endif</dd>
@if($account->channel === 'delivery')<dt>Endereço</dt><dd>{{ $account->address }}</dd><dt>Zona</dt><dd>{{ $account->zone?->name }}</dd>@endif
@if($account->expected_at)<dt>Previsão</dt><dd>{{ $account->expected_at->timezone('Africa/Maputo')->format('H:i') }}</dd>@endif
@if($account->instructions)<dt>Instruções</dt><dd>{{ $account->instructions }}</dd>@endif
@if($account->courier)<dt>Responsável pela entrega</dt><dd>{{ $account->courier }}@if($account->dispatched_at) · saiu às {{ $account->dispatched_at->timezone('Africa/Maputo')->format('H:i') }}@endif</dd>@endif
@if($account->fulfilment && $account->fulfilment !== 'dispatched')<dt>{{ \App\Models\ServiceAccount::STAGES[$account->fulfilment] }}</dt><dd>{{ $fulfilledAt }}@if($account->failure_reason) · {{ $account->failure_reason }}@endif</dd>@endif
</dl>
@can('orders.create')
@if($open)
@if($account->channel === 'takeaway')
<form method="post" action="{{ route('pos.command', 'channel-pickup') }}" class="mt-3">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
@include('pos.stock-shortage', ['prefix' => 'pickup-shortage'])
<button class="btn btn-success w-100 mt-2">Confirmar levantamento pelo cliente</button></form>
@else
<form method="post" action="{{ route('pos.command', 'channel-dispatch') }}" class="mt-3">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<div class="d-flex gap-2 align-items-end"><div class="flex-grow-1"><label class="form-label small" for="dispatch-courier">Responsável pela entrega</label><input class="form-control" id="dispatch-courier" name="courier" maxlength="120" value="{{ $account->courier }}" required></div>
<button class="btn btn-success text-nowrap">Confirmar saída</button></div>
@include('pos.stock-shortage', ['prefix' => 'dispatch-shortage'])</form>
@endif
<p class="small text-secondary mt-2 mb-0">Exige o pedido todo cobrado e pago e nada por preparar na cozinha. Os pedidos prontos da cozinha ficam entregues.</p>
<details class="mt-3"><summary>Alterar dados do cliente</summary>
<form method="post" action="{{ route('pos.command', 'channel-update') }}" class="mt-2">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
@include('pos.channel-fields', ['channel' => $account->channel, 'prefix' => 'edit'])
@if($account->channel === 'delivery')<p class="small text-secondary mt-2">Mudar de zona substitui a taxa ainda não cobrada pela da nova zona.</p>@endif
<button class="btn btn-outline-dark mt-2">Guardar dados</button></form>
</details>
<details class="mt-3"><summary class="text-danger">Cancelar o pedido</summary>
<form method="post" action="{{ route('pos.command', 'channel-cancel') }}" class="mt-2">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<p class="small text-secondary">Cancela tudo o que não foi cobrado, incluindo o que está na cozinha. Se já houve pagamento, faça antes a devolução e o reembolso na venda.</p>
<label class="form-label" for="order-cancel-physical">Uso físico do que foi preparado</label><select class="form-select mb-2" id="order-cancel-physical" name="physical_state" required><option value="">Selecione</option><option value="not_used">Ainda não usado</option><option value="used">Já usado</option></select>
<label class="form-label" for="order-cancel-destination">Destino físico (obrigatório se já usado)</label><input class="form-control" id="order-cancel-destination" name="destination" maxlength="300">
@include('pos.approval', ['prefix' => 'order-cancel', 'reasonLabel' => 'Motivo do cancelamento'])
<button class="btn btn-outline-danger mt-3">Autorizar cancelamento do pedido</button></form>
</details>
@elseif($account->fulfilment === 'dispatched' && $account->state === 'open')
<form method="post" action="{{ route('pos.command', 'channel-deliver') }}" class="mt-3">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<button class="btn btn-success w-100">Confirmar entrega ao cliente</button></form>
<details class="mt-3"><summary>A entrega falhou</summary>
<form method="post" action="{{ route('pos.command', 'channel-fail') }}" class="mt-2">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<label class="form-label" for="fail-reason">O que aconteceu</label><input class="form-control" id="fail-reason" name="failure_reason" minlength="5" maxlength="300" required>
<p class="small text-secondary mt-2">Regista a falha e encerra o pedido. Não devolve dinheiro nem repõe stock automaticamente: trate a devolução na venda, se for o caso.</p>
<button class="btn btn-outline-danger">Registar falha</button></form>
</details>
@endif
@endcan
