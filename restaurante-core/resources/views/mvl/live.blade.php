@include('mvl.qr-orders')
@php($q = fn ($value) => \App\Support\Money::quantityDisplay((string) $value))
<section class="workspace-card mb-3" aria-labelledby="items-title"><h2 class="h6" id="items-title">Consumo da mesa</h2>
@if($account->state !== 'open')<p class="text-secondary mb-0">Este atendimento já foi encerrado no caixa.</p>@endif
<ul class="list-unstyled mb-0">
@forelse($account->items as $item)
@php($left = \Brick\Math\BigDecimal::of($item->quantity)->minus($item->cancelled_quantity)->minus($item->transferred_quantity))
<li class="border-bottom py-2" data-item="{{ $item->id }}"><div class="d-flex justify-content-between gap-2"><span><strong>{{ $q($left) }} {{ $item->unit }}</strong> {{ $item->name }}</span>
@if($item->unsent()->isPositive())<span class="badge text-bg-warning align-self-start">Por enviar {{ $q($item->unsent()) }}</span>@elseif($left->isPositive())<span class="badge text-bg-light border align-self-start">Enviado</span>@endif</div>
@if($item->note)<span class="d-block small text-secondary">{{ $item->note }}</span>@endif
@if(\Brick\Math\BigDecimal::of($item->cancelled_quantity)->isPositive())<span class="d-block small text-danger">Cancelado {{ $q($item->cancelled_quantity) }}</span>@endif
@if(\Brick\Math\BigDecimal::of($item->sold_quantity)->isPositive())<span class="d-block small text-secondary">Já cobrado {{ $q($item->sold_quantity) }}</span>@endif
</li>
@empty<li class="text-secondary">Ainda sem consumo. Adicione produtos abaixo.</li>@endforelse
</ul></section>

<section class="workspace-card mb-3" aria-labelledby="kitchen-title"><h2 class="h6" id="kitchen-title">Cozinha</h2>
@forelse($tickets as $ticket)
<div class="border-bottom py-2" data-ticket="{{ $ticket->number }}"><div class="d-flex justify-content-between align-items-center gap-2">
<span>Pedido <strong>{{ $ticket->number }}</strong> · {{ $ticket->sent_at->timezone('Africa/Maputo')->format('H:i') }}</span>
<span class="badge {{ ['pending' => 'text-bg-secondary', 'preparing' => 'text-bg-primary', 'ready' => 'text-bg-success', 'delivered' => 'text-bg-light border', 'cancelled' => 'text-bg-danger'][$ticket->state] }}">{{ $ticket->stateLabel() }}</span></div>
<span class="small text-secondary">{{ $ticket->lines->map(fn ($line) => $q($line->attached()).' '.$line->name)->implode(' · ') }}</span>
@if($ticket->state === 'ready' && $account->state === 'open')
<form class="mt-2" method="post" action="{{ route('mvl.command', 'kitchen-deliver') }}" data-mvl-form>@include('pos.key', ['version' => $ticket->version])
<input type="hidden" name="ticket_id" value="{{ $ticket->id }}"><input type="hidden" name="account_id" value="{{ $account->id }}">
<button class="btn btn-success w-100">Levei à mesa · pedido {{ $ticket->number }}</button></form>
@endif
</div>
@empty<p class="text-secondary mb-0">Nada enviado para a cozinha.</p>@endforelse
</section>

@if($account->billPending())
<p class="alert alert-info mb-3" data-bill-pending>Conta pedida ao caixa às {{ $account->bill_requested_at->timezone('Africa/Maputo')->format('H:i') }}{{ $account->billRequester ? ' por '.$account->billRequester->name : '' }}. O pagamento é feito no caixa.</p>
@endif
