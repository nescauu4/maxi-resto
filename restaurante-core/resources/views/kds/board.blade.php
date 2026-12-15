@php($stockActive = \App\Actions\Erp\Consumption::active(auth()->user()))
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
<div class="d-flex justify-content-between align-items-center small mb-2">
@php($print = $ticket->latestPrint)
@php($printed = $print && in_array($print->state, \App\Models\PrintJob::DONE, true))
<span>@if($print && in_array($print->state, ['failed', 'uncertain', 'pending'], true))<span class="text-danger fw-semibold">Impressão: {{ \App\Models\PrintJob::STATES[$print->state] }}</span>@elseif($print && in_array($print->state, ['queued', 'sending'], true))<span class="text-secondary">{{ \App\Models\PrintJob::STATES[$print->state] }}</span>@elseif($print){{ $print->state === 'sent' ? 'Enviado à impressora' : 'Impresso' }} ({{ $print->label() }})@endif</span>
@if(! $print || ! in_array($print->state, \App\Models\PrintJob::OPEN, true))
<span class="d-flex gap-2">@if($print && $print->state === 'sent')<a class="btn btn-link btn-sm p-0" href="{{ route('kds.print', $print->id) }}" target="_blank">Não saiu?</a>@endif
<form method="post" action="{{ route('kds.command', 'print') }}" @unless($printer ?? null) target="_blank" data-kds-print @endunless>@include('pos.key')<input type="hidden" name="document_type" value="kitchen_ticket"><input type="hidden" name="document_id" value="{{ $ticket->id }}">
@if($printed)<input type="hidden" name="reason" value="Reimpressão pedida na cozinha">@endif
<button class="btn btn-link btn-sm p-0">{{ $printed ? 'Reimprimir' : 'Imprimir' }}</button></form></span>
@else<a class="btn btn-link btn-sm p-0" href="{{ route('kds.print', $print->id) }}" target="_blank">{{ in_array($print->state, ['queued', 'sending'], true) ? 'Ver impressão' : 'Confirmar impressão' }}</a>@endif
</div>
@if($operation)
<form method="post" action="{{ route('kds.command', $operation) }}">@include('pos.key', ['version' => $ticket->version])<input type="hidden" name="ticket_id" value="{{ $ticket->id }}">
<button class="btn {{ $state === 'pending' ? 'btn-dark' : 'btn-success' }} btn-lg w-100">{{ $button }}</button></form>
@if($state === 'pending' && $stockActive)<a class="btn btn-link btn-sm p-0 mt-1" href="{{ route('kds.shortage', $ticket->id) }}">Falta ingrediente? Autorizar com o gerente</a>@endif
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
