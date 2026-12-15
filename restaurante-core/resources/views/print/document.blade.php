<!doctype html>
<html lang="pt-MZ">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $job->document_type === 'sale_receipt' ? 'Comprovativo · venda '.$sale->id : 'Cozinha · pedido '.$ticket->number }}</title>
@vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="print-page">
@php($pos = $job->document_type === 'sale_receipt')
@php($commandRoute = $pos ? 'pos.command' : 'kds.command')
<main class="print-controls container py-4">
@if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<p class="eyebrow mb-1">IMPRESSÃO · {{ $job->label() }}</p>
<h1 class="h4">{{ $pos ? 'Comprovativo da venda #'.$sale->id : 'Pedido de cozinha #'.$ticket->number }}</h1>
<p class="small text-secondary">Pedida por {{ $job->requester->name }} {{ $job->device ? 'em '.$job->device->name : '(impressão automática)' }} às {{ $job->requested_at->timezone('Africa/Maputo')->format('H:i') }}@if($job->reason) · Motivo: {{ $job->reason }}@endif. Estado: <strong>{{ \App\Models\PrintJob::STATES[$job->state] }}</strong>@if($job->printer) · impressora {{ $job->printer->name }}@endif.</p>
@if($job->printer_id && $job->last_error)<div class="alert alert-warning small" role="status">{{ $job->last_error }}@if($job->attempts) (tentativas: {{ $job->attempts }})@endif</div>@endif
@if(in_array($job->state, ['queued', 'sending'], true))<p class="small">A cópia está na fila do serviço de impressão. Recarregue a página para ver o estado.@if($job->state === 'queued') Se a impressora não estiver disponível, pode cancelar o envio.@endif</p>@endif
@if($job->state === 'sent')<p class="small">A impressora aceitou a cópia. Se o papel não saiu (sem papel, encravado), registe «Não saiu»: a próxima cópia volta a ser o original.</p>@endif
@if(! $job->printer_id && in_array($job->state, ['pending', 'uncertain'], true))
<div class="d-flex gap-2 flex-wrap mb-2"><button type="button" class="btn btn-dark" data-print-now @if($job->state === 'pending' && session('print_new') === $job->id) data-auto-print @endif>Imprimir</button></div>
@endif
@if(\App\Actions\Pos\Printing::RESULTS[$job->state] ?? false)
<form method="post" action="{{ route($commandRoute, 'print-result') }}" class="workspace-card mt-3">@include('pos.key', ['version' => $job->version])
<input type="hidden" name="document_type" value="{{ $job->document_type }}"><input type="hidden" name="job_id" value="{{ $job->id }}">
<fieldset><legend class="h6">{{ $job->state === 'queued' ? 'Cancelar esta cópia' : 'Confirme o que saiu na impressora' }}</legend>
@foreach(\App\Actions\Pos\Printing::RESULTS[$job->state] as $state)
<label class="form-check"><input class="form-check-input" type="radio" name="state" value="{{ $state }}" required> <span class="form-check-label">{{ $job->state === 'queued' ? 'Cancelar o envio (ainda não foi enviada à impressora)' : ['printed' => 'Saiu completo e legível', 'failed' => 'Não saiu (sem papel, erro, cancelado)', 'uncertain' => 'Não sei — verificar mais tarde'][$state] }}</span></label>
@endforeach</fieldset>
<label class="form-label small mt-2" for="result-note">Observação (opcional)</label><input class="form-control" id="result-note" name="result_note" maxlength="300">
<button class="btn btn-outline-dark mt-3">Registar resultado</button>
<p class="small text-secondary mt-2 mb-0">Se não tiver a certeza, não volte a imprimir às cegas: verifique o papel. Uma nova cópia depois de uma impressão feita ou incerta fica marcada como reimpressão.</p>
</form>
@endif
<p class="mt-3"><a href="{{ $pos ? route('pos.sales.show', $sale) : route('kds.index') }}">{{ $pos ? 'Voltar à venda' : 'Voltar à cozinha' }}</a>@unless($pos) · pode fechar este separador.@endunless</p>
<h2 class="h6 mt-4">Cópias deste documento</h2>
<ol class="small">@foreach($copies as $copy)<li>{{ $copy->label() }} · {{ \App\Models\PrintJob::STATES[$copy->state] }} · {{ $copy->requested_at->timezone('Africa/Maputo')->format('d/m H:i') }}</li>@endforeach</ol>
<h2 class="h6 mt-4">Pré-visualização</h2>
</main>
<article class="print-paper" data-print-paper>
@if($job->copy_kind === 'reprint')<p class="print-mark">*** REIMPRESSÃO N.º {{ $job->copy_number - 1 }} ***<br>Original de {{ ($copies->where('copy_kind', 'original')->first(fn ($copy) => in_array($copy->state, \App\Models\PrintJob::DONE, true)) ?? $copies->first())->requested_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }}</p>@endif
@if($pos)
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
<p class="print-kitchen-number">#{{ $ticket->number }}</p>
<p class="mb-1"><strong>{{ $ticket->label }}</strong><br>Enviado às {{ $ticket->sent_at->timezone('Africa/Maputo')->format('H:i') }}</p>
<ul class="print-kitchen-lines">@foreach($ticket->lines as $line)
@if($line->attached()->isPositive())<li><strong>{{ \App\Support\Money::quantityDisplay((string) $line->attached()) }} ×</strong> {{ $line->name }}@if($line->note)<br>&gt;&gt; {{ $line->note }}@endif @if($line->transfer_note)<br>{{ $line->transfer_note }}@endif</li>@endif
@if(\Brick\Math\BigDecimal::of($line->cancelled_quantity)->isPositive())<li>CANCELADO: {{ \App\Support\Money::quantityDisplay($line->cancelled_quantity) }} × {{ $line->name }}</li>@endif
@endforeach</ul>
@endif
<p class="print-footer">{{ $job->label() }} · impresso {{ now()->timezone('Africa/Maputo')->format('d/m/Y H:i') }}</p>
</article>
</body>
</html>
