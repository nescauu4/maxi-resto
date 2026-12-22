@include('mvl.queue')
@php($q = fn ($value) => \App\Support\Money::quantityDisplay((string) $value))
@if($account->billPending())
<div class="notice wait" data-bill-pending>@include('ui.icon', ['name' => 'ReceiptText'])<div>Conta pedida ao caixa às {{ $account->bill_requested_at->timezone('Africa/Maputo')->format('H:i') }}{{ $account->billRequester ? ' por '.$account->billRequester->name : '' }}. O pagamento é feito no caixa.</div></div>
@endif
<section class="panel" aria-labelledby="items-title"><div class="panelTop"><h2 id="items-title">Consumo da mesa</h2></div><div class="detailList">
@if($account->state !== 'open')<p class="none">Este atendimento já foi encerrado no caixa.</p>@endif
@forelse($account->items as $item)
@php($left = \Brick\Math\BigDecimal::of($item->quantity)->minus($item->cancelled_quantity)->minus($item->transferred_quantity))
<article class="entry" data-item="{{ $item->id }}"><div class="keyline"><strong>{{ $q($left) }} {{ $item->unit }} {{ $item->name }}</strong>
@if($item->unsent()->isPositive())<em class="flag wait">Por enviar {{ $q($item->unsent()) }}</em>@elseif($left->isPositive())<em class="flag grey">Enviado</em>@endif</div>
@if($item->note)<p>{{ $item->note }}</p>@endif
@if(\Brick\Math\BigDecimal::of($item->cancelled_quantity)->isPositive())<p class="lineCancel">Cancelado {{ $q($item->cancelled_quantity) }}</p>@endif
@if(\Brick\Math\BigDecimal::of($item->sold_quantity)->isPositive())<p>Já cobrado {{ $q($item->sold_quantity) }}</p>@endif
</article>
@empty<p class="none">Ainda sem consumo. Adicione produtos abaixo.</p>@endforelse
</div></section>

<section class="panel" aria-labelledby="kitchen-title"><div class="panelTop"><h2 id="kitchen-title">Cozinha</h2></div><div class="detailList">
@forelse($tickets as $ticket)
<article class="entry" data-ticket="{{ $ticket->number }}"><div class="keyline"><strong>Pedido {{ $ticket->number }} · {{ $ticket->sent_at->timezone('Africa/Maputo')->format('H:i') }}</strong>
<em class="flag {{ ['pending' => 'wait', 'preparing' => 'blue', 'ready' => 'good', 'delivered' => 'grey', 'cancelled' => 'bad'][$ticket->state] }}">{{ $ticket->stateLabel() }}</em></div>
<p>{{ $ticket->lines->map(fn ($line) => $q($line->attached()).' '.$line->name)->implode(' · ') }}</p>
@if($ticket->state === 'ready' && $account->state === 'open')
<form method="post" action="{{ route('mvl.command', 'kitchen-deliver') }}" data-mvl-form>@include('pos.key', ['version' => $ticket->version])
<input type="hidden" name="ticket_id" value="{{ $ticket->id }}"><input type="hidden" name="account_id" value="{{ $account->id }}">
<button class="btn mainBtn w-100 mt-2">@include('ui.icon', ['name' => 'Check'])Levei à mesa · pedido {{ $ticket->number }}</button></form>
@endif
</article>
@empty<p class="none">Nada enviado para a cozinha.</p>@endforelse
</div></section>
