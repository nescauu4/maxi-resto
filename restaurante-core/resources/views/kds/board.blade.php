@php($stockActive = \App\Actions\Erp\Consumption::active(auth()->user()))
@php($columns = ['pending' => ['Por preparar', 'start', 'Confirmar preparação', 'CookingPot'], 'preparing' => ['Em preparação', 'ready', 'Marcar pronto', 'Check'], 'ready' => ['Pronto · a aguardar entrega', null, null, null]])
@php($events = $tickets->flatMap(fn ($ticket) => collect(['t'.$ticket->id])->merge($ticket->lines->filter(fn ($line) => \Brick\Math\BigDecimal::of($line->cancelled_quantity)->isPositive())->map(fn ($line) => 'c'.$line->id.':'.$line->cancelled_quantity)))->implode(' '))
@php($activeCount = $tickets->whereIn('state', array_keys($columns))->count())
@php($readyCount = $tickets->where('state', 'ready')->count())
@php($cancelled = $tickets->where('state', 'cancelled'))
@php($station = \App\Models\Device::where('establishment_id', auth()->user()->establishment_id)->find(session('kds_display.id'))?->name)
<div data-kds-board data-kds-events="{{ $events }}" data-active="{{ $activeCount }}" data-ready="{{ $readyCount }}" class="{{ $readyCount ? '' : 'noReady' }}">
@if($cancelled->isNotEmpty())
<section class="notice bad" aria-labelledby="kds-cancelled">@include('ui.icon', ['name' => 'CircleAlert'])<div><strong id="kds-cancelled">Cancelados nos últimos {{ \App\Http\Controllers\Kds\KitchenController::CANCELLED_MINUTES }} min — não preparar</strong>
@foreach($cancelled as $ticket)<div>#{{ $ticket->number }} · {{ $ticket->label }} · {{ $ticket->lines->map(fn ($line) => \App\Support\Money::quantityDisplay($line->cancelled_quantity).' '.$line->name)->implode(', ') }}</div>@endforeach</div></section>
@endif
@if($activeCount)
<div class="board">
@foreach($columns as $state => [$title, $operation, $button, $icon])
@php($column = $tickets->where('state', $state))
<section class="stage col{{ $loop->index }}" aria-labelledby="kds-{{ $state }}"><div class="stageTop"><h2 id="kds-{{ $state }}">{{ $title }}</h2><span>{{ $column->count() }}</span></div>
<div class="jobList">
@forelse($column as $ticket)
@php($since = ['pending' => $ticket->sent_at, 'preparing' => $ticket->started_at, 'ready' => $ticket->ready_at][$state])
@php($print = $ticket->latestPrint)
@php($printed = $print && in_array($print->state, \App\Models\PrintJob::DONE, true))
<article class="job" data-kds-ticket="{{ $ticket->id }}">
<div class="jobHead"><div><small>Pedido #{{ $ticket->number }}</small><h3>{{ $ticket->label }}</h3></div><span title="{{ $since->timezone('Africa/Maputo')->format('H:i') }}">@include('ui.icon', ['name' => 'Clock', 'size' => 17]){{ (int) $since->diffInMinutes(now()) }} min</span></div>
<div class="jobItems">
@foreach($ticket->lines as $line)
@if($line->attached()->isPositive())<div><b>{{ \App\Support\Money::quantityDisplay((string) $line->attached()) }}{{ $line->unit === 'un' ? '×' : ' '.$line->unit }}</b><section>{{ $line->name }}@if($line->station === 'snack_bar') <span class="flag blue">Snack bar</span>@endif @if($line->note)<small>{{ $line->note }}</small>@endif @if($line->transfer_note)<small class="jobMove">{{ $line->transfer_note }}</small>@endif</section></div>@endif
@if(\Brick\Math\BigDecimal::of($line->cancelled_quantity)->isPositive())<div class="jobCancel"><b>{{ \App\Support\Money::quantityDisplay($line->cancelled_quantity) }}{{ $line->unit === 'un' ? '×' : ' '.$line->unit }}</b><section><s>{{ $line->name }}</s> · Cancelado</section></div>@endif
@endforeach
</div>
@php($slips = array_filter(['kitchen' => $print, 'snack_bar' => $ticket->latestBarPrint]))
@if($slips || ! $operation)
<div class="jobFoot">@foreach($slips as $place => $slip)<div>@if($ticket->latestBarPrint){{ \App\Models\Category::STATIONS[$place] }}: @endif
@if(in_array($slip->state, ['failed', 'uncertain', 'pending'], true))<a class="text-danger" href="{{ route('kds.print', $slip->id) }}" target="_blank">Impressão: {{ \App\Models\PrintJob::STATES[$slip->state] }}</a>
@elseif(in_array($slip->state, ['queued', 'sending'], true))<a href="{{ route('kds.print', $slip->id) }}" target="_blank">{{ \App\Models\PrintJob::STATES[$slip->state] }}</a>
@else{{ $slip->state === 'sent' ? 'Enviado à impressora' : 'Impresso' }} ({{ $slip->label() }})@if($slip->state === 'sent' || $place === 'snack_bar') · <a href="{{ route('kds.print', $slip->id) }}" target="_blank">{{ $slip->state === 'sent' ? 'Não saiu?' : 'Ver' }}</a>@endif @endif</div>@endforeach
@unless($operation)<div>Pronto às {{ $ticket->ready_at->timezone('Africa/Maputo')->format('H:i') }}. A entrega é confirmada no POS.</div>@endunless</div>
@endif
<div class="jobBtns">
@if(! $print || ! in_array($print->state, \App\Models\PrintJob::OPEN, true))
<form class="printJob" method="post" action="{{ route('kds.command', 'print') }}" @unless($printer ?? null) target="_blank" data-kds-print @endunless>@include('pos.key')<input type="hidden" name="document_type" value="kitchen_ticket"><input type="hidden" name="document_id" value="{{ $ticket->id }}">
@if($printed)<input type="hidden" name="reason" value="Reimpressão pedida na cozinha">@endif
<button class="tool" aria-label="{{ $printed ? 'Reimprimir' : 'Imprimir' }} pedido {{ $ticket->number }}" title="{{ $printed ? 'Reimprimir' : 'Imprimir' }} pedido {{ $ticket->number }}">@include('ui.icon', ['name' => 'Printer'])</button></form>
@else<a class="tool" href="{{ route('kds.print', $print->id) }}" target="_blank" aria-label="Ver impressão do pedido {{ $ticket->number }}" title="Ver impressão do pedido {{ $ticket->number }}">@include('ui.icon', ['name' => 'Printer'])</a>@endif
@if($state === 'pending' && $stockActive)<a class="tool" href="{{ route('kds.shortage', $ticket->id) }}" aria-label="Falta de ingrediente: autorizar com o gerente" title="Falta ingrediente? Autorizar com o gerente">@include('ui.icon', ['name' => 'CircleAlert'])</a>@endif
@if($operation)
<form method="post" action="{{ route('kds.command', $operation) }}">@include('pos.key', ['version' => $ticket->version])<input type="hidden" name="ticket_id" value="{{ $ticket->id }}">
<button class="btn mainBtn">@include('ui.icon', ['name' => $icon]){{ $button }}</button></form>
@endif
</div>
</article>
@empty<div class="noJobs">Sem pedidos</div>@endforelse
</div>
</section>
@endforeach
</div>
@else
<div class="emptyK emptyQueue">@include('ui.art', ['name' => 'chef'])<h2>A aguardar novos pedidos para <span>{{ $station }}</span>...</h2><p>Os pedidos enviados pelas mesas aparecem nesta estação.</p></div>
@endif
<div class="emptyK emptyReady">@include('ui.art', ['name' => 'chef'])<h2>Sem pedidos prontos</h2><p>Consulte os pedidos em curso na cozinha.</p><button type="button" class="btn basic" data-kds-view="queue">@include('ui.icon', ['name' => 'ArrowLeft'])Ver fila</button></div>
</div>
