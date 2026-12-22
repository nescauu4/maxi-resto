@php($q = fn ($value) => \App\Support\Money::quantityDisplay((string) $value))
@if($qrOrders->isNotEmpty())
<section class="panel" aria-labelledby="qr-title"><div class="panelTop"><h2 id="qr-title">Pedidos do cliente (QR) por aprovar · {{ $qrOrders->count() }}</h2></div><div class="pad">
<p class="none">Confirme na mesa: o cliente mostra o código no telemóvel. Aprovar envia o pedido para a cozinha.</p>
@foreach($qrOrders as $order)
<article class="entry" data-qr-order="{{ $order->reference() }}">
<div class="keyline"><strong>{{ $order->table->name }} · {{ $order->reference() }} · {{ $order->submitted_at->timezone('Africa/Maputo')->format('H:i') }}</strong><em class="flag blue">Código {{ $order->session->code }}</em></div>
<ul>@foreach($order->lines as $line)<li><strong>{{ $q($line->quantity) }} {{ $line->unit }}</strong> {{ $line->name }}@if($line->note) · {{ $line->note }}@endif</li>@endforeach</ul>
<div class="keyline"><span>Total</span><strong>{{ \App\Support\Money::display($order->total_cents) }}</strong></div>
@if($order->state === 'review')
<p class="text-danger">O preço mudou depois do envio: aguarda que o cliente aceite os novos valores.</p>
@else
<form method="post" action="{{ route('mvl.command', 'qr-approve') }}" data-mvl-form>@include('pos.key', ['version' => $order->version])<input type="hidden" name="qr_order_id" value="{{ $order->id }}">
<button class="btn mainBtn w-100">Aprovar e enviar para a cozinha</button></form>
@endif
<details class="fold"><summary>Recusar este pedido</summary>
<form class="editForm" method="post" action="{{ route('mvl.command', 'qr-reject') }}" data-mvl-form>@include('pos.key', ['version' => $order->version])<input type="hidden" name="qr_order_id" value="{{ $order->id }}">
<label for="reject-{{ $order->id }}">Motivo (o cliente vê)<input class="form-control" id="reject-{{ $order->id }}" name="reason" minlength="3" maxlength="300" required></label>
<button class="btn dangerBtn w-100">Recusar pedido</button></form></details>
</article>
@endforeach
</div></section>
@endif
