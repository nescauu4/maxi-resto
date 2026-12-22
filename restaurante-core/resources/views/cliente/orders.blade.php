@php($q = fn ($value) => \App\Support\Money::quantityDisplay((string) $value))
@if($calls->isNotEmpty())
<section class="panel" aria-labelledby="calls-title"><div class="panelTop"><h2 id="calls-title">Chamadas</h2></div><div class="pad">
@foreach($calls as $call)
<article class="entry" data-qr-call="{{ $call->kind }}"><div class="keyline"><strong>{{ \App\Models\QrCall::KINDS[$call->kind] }} · {{ $call->created_at->timezone('Africa/Maputo')->format('H:i') }}</strong>
<em class="flag {{ ['open' => 'wait', 'accepted' => 'good'][$call->state] ?? 'grey' }}">{{ \App\Models\QrCall::STATES[$call->state] }}</em></div>
@if($call->state === 'open')
<form method="post" action="{{ route('cliente.call.cancel', $call->id) }}">@csrf<input type="hidden" name="version" value="{{ $call->version }}"><button class="btn basic w-100">Cancelar a chamada</button></form>
@endif
</article>
@endforeach
</div></section>
@endif
<section class="panel" aria-labelledby="orders-title"><div class="panelTop"><h2 id="orders-title">Os seus pedidos</h2></div><div class="pad">
@forelse($orders as $order)
<article class="entry" data-qr-order="{{ $order->reference() }}">
<div class="keyline"><strong>Pedido {{ $order->reference() }} · {{ $order->submitted_at->timezone('Africa/Maputo')->format('H:i') }}</strong>
<em class="flag {{ ['pending' => 'wait', 'review' => 'bad', 'approved' => 'good', 'rejected' => 'bad'][$order->state] ?? 'grey' }}">{{ $order->customerState() }}</em></div>
<ul>
@foreach($order->lines as $line)
<li>{{ $q($line->quantity) }} {{ $line->unit }} {{ $line->name }} · {{ \App\Support\Money::display($line->total_cents) }}
@if($line->previous_unit_price !== null && $order->state === 'review')<span class="d-block text-danger">Preço por {{ $line->unit }}: era {{ \App\Support\Money::unitDisplay($line->previous_unit_price) }}, agora {{ \App\Support\Money::unitDisplay($line->unit_price) }} MZN</span>@endif
@if($line->note)<span class="d-block text-secondary">{{ $line->note }}</span>@endif</li>
@endforeach
</ul>
<div class="keyline"><span>Total do pedido</span><strong>{{ \App\Support\Money::display($order->total_cents) }}</strong></div>
@if($order->state === 'rejected')<p class="text-danger">Motivo: {{ $order->reject_reason }}</p>@endif
@if($order->state === 'pending')<p>Ainda não foi para a cozinha.</p>@endif
@if($order->state === 'review')
<p>O preço mudou depois de enviar o pedido. Aceite os novos valores para o garçom poder aprovar, ou retire o pedido.</p>
<form class="mb-2" method="post" action="{{ route('cliente.answer', [$order->id, 'aceitar']) }}">@csrf<input type="hidden" name="version" value="{{ $order->version }}"><button class="btn mainBtn w-100">Aceitar os novos preços</button></form>
@endif
@if(in_array($order->state, \App\Models\QrOrder::AWAITING, true))
<form method="post" action="{{ route('cliente.answer', [$order->id, 'retirar']) }}">@csrf<input type="hidden" name="version" value="{{ $order->version }}"><button class="btn dangerBtn w-100">Retirar o pedido</button></form>
@endif
</article>
@empty<p class="none">Ainda não fez pedidos nesta mesa.</p>@endforelse
</div></section>
