@php($q = fn ($value) => \App\Support\Money::quantityDisplay((string) $value))
@if($calls->isNotEmpty())
<section class="workspace-card mb-3" aria-labelledby="calls-title"><h2 class="h6" id="calls-title">Chamadas</h2>
@foreach($calls as $call)
<div class="border-bottom py-2" data-qr-call="{{ $call->kind }}"><div class="d-flex justify-content-between align-items-start gap-2"><span>{{ \App\Models\QrCall::KINDS[$call->kind] }} · {{ $call->created_at->timezone('Africa/Maputo')->format('H:i') }}</span>
<span class="badge {{ ['open' => 'text-bg-warning', 'accepted' => 'text-bg-success'][$call->state] ?? 'text-bg-light border' }} text-wrap">{{ \App\Models\QrCall::STATES[$call->state] }}</span></div>
@if($call->state === 'open')
<form method="post" action="{{ route('cliente.call.cancel', $call->id) }}" class="mt-2">@csrf<input type="hidden" name="version" value="{{ $call->version }}"><button class="btn btn-outline-secondary btn-sm w-100">Cancelar a chamada</button></form>
@endif
</div>
@endforeach
</section>
@endif
<section class="workspace-card mb-3" aria-labelledby="orders-title"><h2 class="h6" id="orders-title">Os seus pedidos</h2>
@forelse($orders as $order)
<article class="border-bottom py-2" data-qr-order="{{ $order->reference() }}">
<div class="d-flex justify-content-between align-items-start gap-2"><span>Pedido <strong>{{ $order->reference() }}</strong> · {{ $order->submitted_at->timezone('Africa/Maputo')->format('H:i') }}</span>
<span class="badge {{ ['pending' => 'text-bg-warning', 'review' => 'text-bg-danger', 'approved' => 'text-bg-success', 'rejected' => 'text-bg-danger'][$order->state] ?? 'text-bg-light border' }} text-wrap">{{ $order->customerState() }}</span></div>
<ul class="list-unstyled small mb-1 mt-1">
@foreach($order->lines as $line)
<li>{{ $q($line->quantity) }} {{ $line->unit }} {{ $line->name }} · {{ \App\Support\Money::display($line->total_cents) }}
@if($line->previous_unit_price !== null && $order->state === 'review')<span class="d-block text-danger">Preço por {{ $line->unit }}: era {{ \App\Support\Money::unitDisplay($line->previous_unit_price) }}, agora {{ \App\Support\Money::unitDisplay($line->unit_price) }} MZN</span>@endif
@if($line->note)<span class="d-block text-secondary">{{ $line->note }}</span>@endif</li>
@endforeach
</ul>
<p class="small mb-1">Total do pedido: <strong>{{ \App\Support\Money::display($order->total_cents) }}</strong></p>
@if($order->state === 'rejected')<p class="small text-danger mb-1">Motivo: {{ $order->reject_reason }}</p>@endif
@if($order->state === 'pending')<p class="small text-secondary mb-1">Ainda não foi para a cozinha.</p>@endif
@if($order->state === 'review')
<p class="small mb-2">O preço mudou depois de enviar o pedido. Aceite os novos valores para o garçom poder aprovar, ou retire o pedido.</p>
<form method="post" action="{{ route('cliente.answer', [$order->id, 'aceitar']) }}" class="mb-2">@csrf<input type="hidden" name="version" value="{{ $order->version }}"><button class="btn btn-dark w-100">Aceitar os novos preços</button></form>
@endif
@if(in_array($order->state, \App\Models\QrOrder::AWAITING, true))
<form method="post" action="{{ route('cliente.answer', [$order->id, 'retirar']) }}">@csrf<input type="hidden" name="version" value="{{ $order->version }}"><button class="btn btn-outline-danger btn-sm w-100">Retirar o pedido</button></form>
@endif
</article>
@empty<p class="text-secondary mb-0">Ainda não fez pedidos nesta mesa.</p>@endforelse
</section>
