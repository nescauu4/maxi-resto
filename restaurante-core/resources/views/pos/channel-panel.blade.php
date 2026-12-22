{{-- Takeaway/delivery order panel (POS-07): customer data, state and the next action. --}}
@php($stage = $account->stage())
@php($fulfilledAt = $account->fulfilled_at?->timezone('Africa/Maputo')->format('d/m H:i'))
<dl class="details" data-channel-panel>
<div><dt>Estado</dt><dd>{{ \App\Models\ServiceAccount::STAGES[$stage] }}</dd></div>
<div><dt>Cliente</dt><dd>{{ $account->customer_name }}@if($account->contact) · {{ $account->contact }}@endif</dd></div>
@if($account->channel === 'delivery')<div><dt>Endereço</dt><dd>{{ $account->address }}</dd></div><div><dt>Zona</dt><dd>{{ $account->zone?->name }}</dd></div>@endif
@if($account->expected_at)<div><dt>Previsão</dt><dd>{{ $account->expected_at->timezone('Africa/Maputo')->format('H:i') }}</dd></div>@endif
@if($account->instructions)<div><dt>Instruções</dt><dd>{{ $account->instructions }}</dd></div>@endif
@if($account->courier)<div><dt>Responsável pela entrega</dt><dd>{{ $account->courier }}@if($account->dispatched_at) · saiu às {{ $account->dispatched_at->timezone('Africa/Maputo')->format('H:i') }}@endif</dd></div>@endif
@if($account->fulfilment && $account->fulfilment !== 'dispatched')<div><dt>{{ \App\Models\ServiceAccount::STAGES[$account->fulfilment] }}</dt><dd>{{ $fulfilledAt }}@if($account->failure_reason) · {{ $account->failure_reason }}@endif</dd></div>@endif
</dl>
@can('orders.create')
@if($open)
@if($account->channel === 'takeaway')
<form class="editForm" method="post" action="{{ route('pos.command', 'channel-pickup') }}">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
@include('pos.stock-shortage', ['prefix' => 'pickup-shortage'])
<button class="btn mainBtn">Confirmar levantamento pelo cliente</button></form>
@else
<form class="editForm" method="post" action="{{ route('pos.command', 'channel-dispatch') }}">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<label for="dispatch-courier">Responsável pela entrega<input class="form-control" id="dispatch-courier" name="courier" maxlength="120" value="{{ $account->courier }}" required></label>
@include('pos.stock-shortage', ['prefix' => 'dispatch-shortage'])
<button class="btn mainBtn">Confirmar saída</button></form>
@endif
<p class="none">Exige o pedido todo cobrado e pago e nada por preparar na cozinha. Os pedidos prontos da cozinha ficam entregues.</p>
<details class="fold"><summary>@include('ui.icon', ['name' => 'PencilLine'])Alterar dados do cliente</summary>
<form class="editForm" method="post" action="{{ route('pos.command', 'channel-update') }}">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
@include('pos.channel-fields', ['channel' => $account->channel, 'prefix' => 'edit'])
@if($account->channel === 'delivery')<p>Mudar de zona substitui a taxa ainda não cobrada pela da nova zona.</p>@endif
<button class="btn basic">Guardar dados</button></form>
</details>
<details class="fold"><summary>@include('ui.icon', ['name' => 'Trash2'])Cancelar o pedido</summary>
<form class="editForm" method="post" action="{{ route('pos.command', 'channel-cancel') }}">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<p>Cancela tudo o que não foi cobrado, incluindo o que está na cozinha. Se já houve pagamento, faça antes a devolução e o reembolso na venda.</p>
<label for="order-cancel-physical">Uso físico do que foi preparado<select class="form-select" id="order-cancel-physical" name="physical_state" required><option value="">Selecione</option><option value="not_used">Ainda não usado</option><option value="used">Já usado</option></select></label>
<label for="order-cancel-destination">Destino físico (obrigatório se já usado)<input class="form-control" id="order-cancel-destination" name="destination" maxlength="300"></label>
@include('pos.approval', ['prefix' => 'order-cancel', 'reasonLabel' => 'Motivo do cancelamento'])
<button class="btn dangerBtn">Autorizar cancelamento do pedido</button></form>
</details>
@elseif($account->fulfilment === 'dispatched' && $account->state === 'open')
<form class="editForm" method="post" action="{{ route('pos.command', 'channel-deliver') }}">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<button class="btn mainBtn">Confirmar entrega ao cliente</button></form>
<details class="fold"><summary>@include('ui.icon', ['name' => 'CircleAlert'])A entrega falhou</summary>
<form class="editForm" method="post" action="{{ route('pos.command', 'channel-fail') }}">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<label for="fail-reason">O que aconteceu<input class="form-control" id="fail-reason" name="failure_reason" minlength="5" maxlength="300" required></label>
<p>Regista a falha e encerra o pedido. Não devolve dinheiro nem repõe stock automaticamente: trate a devolução na venda, se for o caso.</p>
<button class="btn dangerBtn">Registar falha</button></form>
</details>
@endif
@endcan
