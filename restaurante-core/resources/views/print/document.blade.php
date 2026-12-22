<!doctype html>
<html lang="pt-MZ">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ match ($job->document_type) { 'sale_receipt' => 'Comprovativo · venda '.$sale->id, 'invoice' => $invoice->title(), 'snack_bar_ticket' => 'Snack bar · pedido '.$ticket->number, default => 'Cozinha · pedido '.$ticket->number } }}</title>
@vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="print-page">
<div class="classic">
@php($bill = $job->document_type === 'invoice')
@php($pos = $bill || $job->document_type === 'sale_receipt')
@php($bar = $job->document_type === 'snack_bar_ticket')
@php($commandRoute = $pos ? 'pos.command' : 'kds.command')
<main class="print-controls">
@include('ui.messages')
<section class="panel"><div class="panelTop"><h1>{{ $bill ? $invoice->title() : ($pos ? 'Comprovativo da venda #'.$sale->id : ($bar ? 'Pedido do snack bar #' : 'Pedido de cozinha #').$ticket->number) }}</h1><span class="flag grey">{{ $job->label() }}</span></div><div class="pad">
<p class="none">Pedida por {{ $job->requester->name }} {{ $job->device ? 'em '.$job->device->name : '(impressão automática)' }} às {{ $job->requested_at->timezone('Africa/Maputo')->format('H:i') }}@if($job->reason) · Motivo: {{ $job->reason }}@endif. Estado: <strong>{{ \App\Models\PrintJob::STATES[$job->state] }}</strong>@if($job->printer) · impressora {{ $job->printer->name }}@endif.</p>
@if($job->printer_id && $job->last_error)<div class="notice wait" role="status"><div>{{ $job->last_error }}@if($job->attempts) (tentativas: {{ $job->attempts }})@endif</div></div>@endif
@if(in_array($job->state, ['queued', 'sending'], true))<p class="none">A cópia está na fila do serviço de impressão. Recarregue a página para ver o estado.@if($job->state === 'queued') Se a impressora não estiver disponível, pode cancelar o envio.@endif</p>@endif
@if($job->state === 'sent')<p class="none">A impressora aceitou a cópia. Se o papel não saiu (sem papel, encravado), registe «Não saiu»: a próxima cópia volta a ser o original.</p>@endif
@if($bill && ! $job->printer_id)<div class="inline" role="group" aria-label="Tamanho do papel"><a class="btn choice {{ $a4 ? '' : 'on' }}" href="{{ route('pos.print', [$job, 'papel' => '80mm']) }}">Papel de 80 mm</a><a class="btn choice {{ $a4 ? 'on' : '' }}" href="{{ route('pos.print', [$job, 'papel' => 'a4']) }}">Folha A4</a></div>@endif
@if(! $job->printer_id && in_array($job->state, ['pending', 'uncertain'], true))
<div class="inline"><button type="button" class="btn mainBtn" data-print-now @if($job->state === 'pending' && session('print_new') === $job->id) data-auto-print @endif>@include('ui.icon', ['name' => 'Printer'])Imprimir</button></div>
@endif
@if(\App\Actions\Pos\Printing::RESULTS[$job->state] ?? false)
<form method="post" action="{{ route($commandRoute, 'print-result') }}" class="approval editForm">@include('pos.key', ['version' => $job->version])
<input type="hidden" name="document_type" value="{{ $job->document_type }}"><input type="hidden" name="job_id" value="{{ $job->id }}">
<fieldset class="editForm"><legend>{{ $job->state === 'queued' ? 'Cancelar esta cópia' : 'Confirme o que saiu na impressora' }}</legend>
@foreach(\App\Actions\Pos\Printing::RESULTS[$job->state] as $state)
<label class="toggleField"><input class="form-check-input" type="radio" name="state" value="{{ $state }}" required><span>{{ $job->state === 'queued' ? 'Cancelar o envio (ainda não foi enviada à impressora)' : ['printed' => 'Saiu completo e legível', 'failed' => 'Não saiu (sem papel, erro, cancelado)', 'uncertain' => 'Não sei — verificar mais tarde'][$state] }}</span></label>
@endforeach</fieldset>
<label for="result-note">Observação (opcional)<input class="form-control" id="result-note" name="result_note" maxlength="300"></label>
<button class="btn basic">Registar resultado</button>
<p>Se não tiver a certeza, não volte a imprimir às cegas: verifique o papel. Uma nova cópia depois de uma impressão feita ou incerta fica marcada como reimpressão.</p>
</form>
@endif
@if($bar && $copies->last()->id === $job->id && ! in_array($job->state, \App\Models\PrintJob::OPEN, true))
<form method="post" action="{{ route('kds.command', 'print') }}">@include('pos.key')<input type="hidden" name="document_type" value="snack_bar_ticket"><input type="hidden" name="document_id" value="{{ $ticket->id }}">
@if($copies->contains(fn ($copy) => in_array($copy->state, \App\Models\PrintJob::DONE, true)))<input type="hidden" name="reason" value="Reimpressão pedida na cozinha">@endif
<button class="btn mainBtn">@include('ui.icon', ['name' => 'Printer'])Imprimir outra vez no snack bar</button></form>
@endif
<p class="inline"><a class="btn basic" href="{{ $pos ? route('pos.sales.show', $sale) : route('kds.index') }}">{{ $pos ? 'Voltar à venda' : 'Voltar à cozinha' }}</a>@unless($pos) · pode fechar este separador.@endunless</p>
</div></section>
<section class="panel"><div class="panelTop"><h2>Cópias deste documento</h2></div><div class="pad"><ol>@foreach($copies as $copy)<li>{{ $copy->label() }} · {{ \App\Models\PrintJob::STATES[$copy->state] }} · {{ $copy->requested_at->timezone('Africa/Maputo')->format('d/m H:i') }}</li>@endforeach</ol></div></section>
</main></div>
@if($bill && $a4)
@include('print.invoice-a4', ['copy' => $job->label()])
@else
<article class="print-paper" data-print-paper>
@if($job->copy_kind === 'reprint')<p class="print-mark">*** REIMPRESSÃO N.º {{ $job->copy_number - 1 }} ***<br>Original de {{ ($copies->where('copy_kind', 'original')->first(fn ($copy) => in_array($copy->state, \App\Models\PrintJob::DONE, true)) ?? $copies->first())->requested_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }}</p>@endif
@if($bill)
@include('print.invoice')
@elseif($pos)
<p class="text-center mb-1"><strong>{{ $establishment->legal_name ?: $establishment->name }}</strong></p>
@if($establishment->address)<p class="text-center mb-1">{{ $establishment->address }}</p>@endif
@if($establishment->contact)<p class="text-center mb-1">{{ $establishment->contact }}</p>@endif
<p class="text-center print-mark">COMPROVATIVO INTERNO<br>Não é fatura nem documento fiscal</p>
<p class="mb-1">Venda #{{ $sale->id }} · {{ $sale->confirmed_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }}<br>Operador: {{ $operator?->name }} · {{ $session?->device?->name }}
@if($sale->serviceAccount)<br>{{ $sale->serviceAccount->label() }}@endif</p>
<table class="print-lines">@foreach($sale->lines as $line)<tr><td>{{ \App\Support\Money::quantityDisplay($line->quantity) }} {{ $line->name }}</td><td class="text-end">{{ \App\Support\Money::display($line->total_cents) }}</td></tr>@endforeach</table>
<table class="print-lines print-totals">
@if($sale->discount_cents > 0)<tr><td>Desconto incluído</td><td class="text-end">{{ \App\Support\Money::display($sale->discount_cents) }}</td></tr>@endif
@if($sale->adjusted_cents)<tr><td>Correções</td><td class="text-end">{{ \App\Support\Money::display($sale->adjusted_cents) }}</td></tr>@endif
<tr><th>Total</th><th class="text-end">{{ \App\Support\Money::display($sale->netTotal()) }}</th></tr>
@foreach($sale->payments->where('state', 'confirmed') as $payment)
<tr><td>{{ __('pos.'.$payment->method) }}@if($payment->method !== 'cash') · {{ $payment->external_reference }}@endif</td><td class="text-end">{{ \App\Support\Money::display($payment->amount_cents) }}</td></tr>
@if($payment->method === 'cash')<tr><td>Entregue / troco</td><td class="text-end">{{ \App\Support\Money::display($payment->tendered_cents) }} / {{ \App\Support\Money::display($payment->change_cents) }}</td></tr>@endif
@endforeach
@if($sale->refunded_cents)<tr><td>Reembolsado</td><td class="text-end">{{ \App\Support\Money::display($sale->refunded_cents) }}</td></tr>@endif
<tr><th>{{ $sale->balance() > 0 ? 'Por pagar' : 'Pago' }}</th><th class="text-end">{{ \App\Support\Money::display($sale->balance() > 0 ? $sale->balance() : $sale->netPaid()) }}</th></tr>
</table>
<p class="text-center mt-2 mb-0">Obrigado pela preferência.</p>
@else
@php($lines = $ticket->linesFor($job->document_type))
@if($bar || $lines->count() < $ticket->lines->count())<p class="print-kitchen-number">{{ $bar ? 'SNACK BAR' : 'COZINHA' }}</p>@endif
<p class="print-kitchen-number">#{{ $ticket->number }}</p>
<p class="mb-1"><strong>{{ $ticket->label }}</strong><br>Enviado às {{ $ticket->sent_at->timezone('Africa/Maputo')->format('H:i') }}</p>
<ul class="print-kitchen-lines">@foreach($lines as $line)
@if($line->attached()->isPositive())<li><strong>{{ \App\Support\Money::quantityDisplay((string) $line->attached()) }} ×</strong> {{ $line->name }}@if($line->note)<br>&gt;&gt; {{ $line->note }}@endif @if($line->transfer_note)<br>{{ $line->transfer_note }}@endif</li>@endif
@if(\Brick\Math\BigDecimal::of($line->cancelled_quantity)->isPositive())<li>CANCELADO: {{ \App\Support\Money::quantityDisplay($line->cancelled_quantity) }} × {{ $line->name }}</li>@endif
@endforeach</ul>
@if($lines->count() < $ticket->lines->count())<p>Também tem artigos {{ $bar ? 'na cozinha' : 'no snack bar' }}.</p>@endif
@endif
<p class="print-footer">{{ $job->label() }} · impresso {{ now()->timezone('Africa/Maputo')->format('d/m/Y H:i') }}</p>
</article>
@endif
</body>
</html>
