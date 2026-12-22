{{-- Invoice of the sale (DEC-026): issued by itself on settlement; printed, corrected with a credit note, or issued by hand when still missing. --}}
<section class="panel" data-invoice><div class="panelTop"><h2>Fatura</h2>@if($currentInvoice)<span class="flag good">Emitida</span>@elseif($sale->netTotal() <= 0)<span class="flag grey">Sem valor a faturar</span>@else<span class="flag wait">Por emitir</span>@endif</div>
<div class="pad">
@foreach($invoices->sortByDesc('id') as $invoice)
@php($copies = $invoicePrints->get($invoice->id, collect()))
@php($pendingCopy = $copies->first(fn ($job) => in_array($job->state, \App\Models\PrintJob::OPEN, true)))
@php($printed = $copies->contains(fn ($job) => in_array($job->state, \App\Models\PrintJob::DONE, true)))
@php($last = $copies->last())
<div class="entry"><div class="keyline"><strong>{{ $invoice->title() }}</strong><strong>{{ \App\Support\Money::display($invoice->total_cents) }}</strong></div>
<p>{{ $invoice->issued_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }} · {{ $invoice->customer_name ?? 'Consumidor final' }}{{ $invoice->customer_nuit ? ' · NUIT '.$invoice->customer_nuit : '' }}@if($invoice->credited) · corrige {{ $invoice->credited->reference }}@elseif($invoice->outstanding() === 0) · anulada por nota de crédito @endif</p>
@if($last)<p>{{ $last->label() }}: {{ mb_strtolower(\App\Models\PrintJob::STATES[$last->state]) }}@if($last->printer) ({{ $last->printer->name }})@endif @if($last->last_error && $last->state !== 'sent')<span class="d-block text-danger">{{ $last->last_error }}</span>@endif</p>@endif
@can('sales.confirm')
@if($pendingCopy)<a class="btn basic w-100" href="{{ route('pos.print', $pendingCopy) }}">Ver a cópia {{ $pendingCopy->state === 'uncertain' ? 'incerta' : ($pendingCopy->state === 'pending' ? 'por confirmar' : 'na fila') }}</a>
@else<form class="editForm" method="post" action="{{ route('pos.command', 'print') }}">@include('pos.key')<input type="hidden" name="document_type" value="invoice"><input type="hidden" name="document_id" value="{{ $invoice->id }}">
@if($printed)<label for="invoice-reprint-{{ $invoice->id }}">Motivo da nova cópia<input class="form-control" id="invoice-reprint-{{ $invoice->id }}" name="reason" minlength="5" maxlength="500" required></label>@endif
<button class="btn {{ $printed ? 'basic' : 'mainBtn' }}">@include('ui.icon', ['name' => 'Printer']){{ $printed ? 'Imprimir outra cópia' : 'Imprimir' }}</button></form>
@if($last && $last->state === 'sent')<p><a href="{{ route('pos.print', $last) }}">O papel não saiu? Registar</a></p>@endif
@endif
@endcan</div>
@endforeach
@if($currentInvoice)
@can('sales.confirm')<details class="fold"><summary>@include('ui.icon', ['name' => 'PencilLine'])Corrigir nome ou NUIT</summary><form class="editForm" method="post" action="{{ route('pos.command', 'invoice-replace') }}">@include('pos.key', ['version' => $sale->version])<input type="hidden" name="sale_id" value="{{ $sale->id }}">
<p>Uma fatura emitida não se altera. Sai uma nota de crédito que a anula e uma fatura nova com os dados certos.</p>
@include('pos.invoice-customer', ['prefix' => 'replace'])@include('pos.approval', ['prefix' => 'replace', 'reasonLabel' => 'Motivo da correção'])<button class="btn dangerBtn">Anular e emitir outra</button></form></details>@endcan
@elseif($sale->netTotal() > 0)
@if($invoiceProblem)<div class="notice wait" role="status">@include('ui.icon', ['name' => 'CircleAlert'])<div>{{ $invoiceProblem }}</div></div>
@else
<p class="none">A fatura sai sozinha quando a venda ficar paga. Se o cliente a quiser antes, emita-a aqui.</p>
@can('sales.confirm')<details class="fold" @if($sale->balance() === 0) open @endif><summary>@include('ui.icon', ['name' => 'ReceiptText'])Emitir a fatura agora</summary><form class="editForm" method="post" action="{{ route('pos.command', 'invoice') }}">@include('pos.key', ['version' => $sale->version])<input type="hidden" name="sale_id" value="{{ $sale->id }}">@include('pos.invoice-customer', ['prefix' => 'issue'])<button class="btn mainBtn">Emitir fatura</button></form></details>@endcan
@endif
@endif
</div></section>
