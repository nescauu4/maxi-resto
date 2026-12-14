@php($columns = ['pending' => ['Por preparar', 'start', 'Confirmar preparação'], 'preparing' => ['Em preparação', 'ready', 'Pronto'], 'ready' => ['Pronto · a aguardar entrega', null, null]])
@php($events = $tickets->flatMap(fn ($ticket) => collect(['t'.$ticket->id])->merge($ticket->lines->filter(fn ($line) => \Brick\Math\BigDecimal::of($line->cancelled_quantity)->isPositive())->map(fn ($line) => 'c'.$line->id.':'.$line->cancelled_quantity)))->implode(' '))
<div class="kds-board" data-kds-board data-kds-events="{{ $events }}">
@foreach($columns as $state => [$title, $operation, $button])
@php($column = $tickets->where('state', $state))
<section class="kds-column" aria-labelledby="kds-{{ $state }}"><h2 class="h5 kds-column-title" id="kds-{{ $state }}">{{ $title }} <span class="badge text-bg-dark">{{ $column->count() }}</span></h2>
@forelse($column as $ticket)
@php($since = ['pending' => $ticket->sent_at, 'preparing' => $ticket->started_at, 'ready' => $ticket->ready_at][$state])
<article class="kds-card kds-{{ $state }}" data-kds-ticket="{{ $ticket->id }}">
<header class="d-flex justify-content-between align-items-baseline gap-2"><strong class="kds-number">#{{ $ticket->number }}</strong><span class="kds-origin">{{ $ticket->label }}</span>
<span class="kds-time" title="{{ $since->timezone('Africa/Maputo')->format('H:i') }}">{{ (int) $since->diffInMinutes(now()) }} min</span></header>
<ul class="kds-lines">
@foreach($ticket->lines as $line)
@if($line->attached()->isPositive())<li><span class="kds-qty">{{ \App\Support\Money::quantityDisplay((string) $line->attached()) }}{{ $line->unit === 'un' ? '×' : ' '.$line->unit }}</span> {{ $line->name }}
@if($line->note)<span class="kds-note">{{ $line->note }}</span>@endif
@if($line->transfer_note)<span class="kds-transfer">{{ $line->transfer_note }}</span>@endif</li>@endif
@if(\Brick\Math\BigDecimal::of($line->cancelled_quantity)->isPositive())<li class="kds-cancelled"><s>{{ \App\Support\Money::quantityDisplay($line->cancelled_quantity) }}{{ $line->unit === 'un' ? '×' : ' '.$line->unit }} {{ $line->name }}</s> <strong>Cancelado</strong></li>@endif
@endforeach
</ul>
@if($operation)
<form method="post" action="{{ route('kds.command', $operation) }}">@include('pos.key', ['version' => $ticket->version])<input type="hidden" name="ticket_id" value="{{ $ticket->id }}">
<button class="btn {{ $state === 'pending' ? 'btn-dark' : 'btn-success' }} btn-lg w-100">{{ $button }}</button></form>
@else
<p class="mb-0 small">Pronto às {{ $ticket->ready_at->timezone('Africa/Maputo')->format('H:i') }}. A entrega é confirmada no POS.</p>
@endif
</article>
@empty<p class="text-secondary">Sem pedidos.</p>@endforelse
</section>
@endforeach
</div>
@php($cancelled = $tickets->where('state', 'cancelled'))
@if($cancelled->isNotEmpty())
<section class="mt-4" aria-labelledby="kds-cancelled"><h2 class="h6" id="kds-cancelled">Cancelados nos últimos {{ \App\Http\Controllers\Kds\KitchenController::CANCELLED_MINUTES }} min — não preparar</h2>
<div class="d-flex flex-wrap gap-2">@foreach($cancelled as $ticket)<span class="kds-cancelled-chip">#{{ $ticket->number }} · {{ $ticket->label }} · {{ $ticket->lines->map(fn ($line) => \App\Support\Money::quantityDisplay($line->cancelled_quantity).' '.$line->name)->implode(', ') }}</span>@endforeach</div>
</section>
@endif
