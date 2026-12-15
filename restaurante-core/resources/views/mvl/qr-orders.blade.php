@php($q = fn ($value) => \App\Support\Money::quantityDisplay((string) $value))
@if($qrOrders->isNotEmpty())
<section class="workspace-card mb-3 border-warning" aria-labelledby="qr-title"><h2 class="h6" id="qr-title">Pedidos do cliente (QR) por aprovar · {{ $qrOrders->count() }}</h2>
<p class="small text-secondary">Confirme na mesa: o cliente mostra o código no telemóvel. Aprovar envia o pedido para a cozinha.</p>
@foreach($qrOrders as $order)
<article class="border-top pt-2 mt-2" data-qr-order="{{ $order->reference() }}">
<div class="d-flex justify-content-between align-items-start gap-2"><span><strong>{{ $order->table->name }}</strong> · {{ $order->reference() }} · {{ $order->submitted_at->timezone('Africa/Maputo')->format('H:i') }}</span>
<span class="badge text-bg-dark text-nowrap">Código {{ $order->session->code }}</span></div>
<ul class="list-unstyled small mb-1 mt-1">@foreach($order->lines as $line)<li><strong>{{ $q($line->quantity) }} {{ $line->unit }}</strong> {{ $line->name }}@if($line->note) · <span class="text-secondary">{{ $line->note }}</span>@endif</li>@endforeach</ul>
<p class="small mb-2">Total {{ \App\Support\Money::display($order->total_cents) }}</p>
@if($order->state === 'review')
<p class="small text-danger mb-2">O preço mudou depois do envio: aguarda que o cliente aceite os novos valores.</p>
@else
<form method="post" action="{{ route('mvl.command', 'qr-approve') }}" class="mb-2" data-mvl-form>@include('pos.key', ['version' => $order->version])<input type="hidden" name="qr_order_id" value="{{ $order->id }}">
<button class="btn btn-success btn-lg w-100">Aprovar e enviar para a cozinha</button></form>
@endif
<details><summary class="small">Recusar este pedido</summary>
<form method="post" action="{{ route('mvl.command', 'qr-reject') }}" class="mt-2" data-mvl-form>@include('pos.key', ['version' => $order->version])<input type="hidden" name="qr_order_id" value="{{ $order->id }}">
<label class="form-label small" for="reject-{{ $order->id }}">Motivo (o cliente vê)</label><input class="form-control mb-2" id="reject-{{ $order->id }}" name="reason" minlength="3" maxlength="300" required>
<button class="btn btn-outline-danger w-100">Recusar pedido</button></form></details>
</article>
@endforeach
</section>
@endif
