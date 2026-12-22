{{-- Invoice or credit note on 80 mm paper; same content as PrintRenderer::invoice(). --}}
@php($m = fn ($cents) => \App\Support\Money::display((int) $cents))
@unless($invoice->live)<p class="print-mark">*** ENSAIO ***<br>Sem valor fiscal</p>@endunless
<p class="text-center mb-1"><strong>{{ $invoice->issuer_name }}</strong>@if($invoice->issuer_trade_name)<br>{{ $invoice->issuer_trade_name }}@endif<br>{{ $invoice->issuer_address }}@if($invoice->issuer_contact)<br>{{ $invoice->issuer_contact }}@endif<br>NUIT {{ $invoice->issuer_nuit }}</p>
<p class="print-mark">{{ mb_strtoupper(\App\Models\Invoice::KINDS[$invoice->kind]) }}<br>{{ $invoice->reference }}</p>
<p class="text-center mb-1">{{ $invoice->issued_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }}</p>
@if($invoice->credited)<p class="mb-1">Refere-se à fatura {{ $invoice->credited->reference }} de {{ $invoice->credited->issued_at->timezone('Africa/Maputo')->format('d/m/Y') }}<br>Motivo: {{ $invoice->reason }}</p>@endif
<p class="mb-1">Cliente: {{ $invoice->customer_name ?? 'Consumidor final' }}@if($invoice->customer_nuit)<br>NUIT: {{ $invoice->customer_nuit }}@endif @if($invoice->customer_address)<br>{{ $invoice->customer_address }}@endif<br>Operador: {{ $invoice->operator->name }} · venda #{{ $invoice->sale_id }}</p>
<table class="print-lines">@foreach($invoice->lines as $line)<tr><td>{{ $line->name }}<br>{{ \App\Support\Money::quantityDisplay($line->quantity) }} {{ $line->unit }} × {{ \App\Support\Money::unitDisplay($line->unit_price) }} ({{ \App\Models\TaxRate::percent($line->rate_bp) }})@if($line->discount_cents > 0)<br>desconto incluído: {{ $m($line->discount_cents) }}@endif</td><td class="text-end text-nowrap">{{ $m($line->total_cents) }}</td></tr>@endforeach</table>
<table class="print-lines print-totals">
@foreach($invoice->taxes as $tax)
<tr><td>Valor sem IVA{{ count($invoice->taxes) > 1 ? ' ('.$tax['name'].')' : '' }}</td><td class="text-end">{{ $m($tax['net_cents']) }}</td></tr>
@if($tax['rate_bp'] > 0)<tr><td>IVA {{ \App\Models\TaxRate::percent($tax['rate_bp']) }}</td><td class="text-end">{{ $m($tax['tax_cents']) }}</td></tr>@endif
@if($tax['note'])<tr><td colspan="2">{{ $tax['note'] }}</td></tr>@endif
@endforeach
<tr><th>TOTAL</th><th class="text-end">{{ $m($invoice->total_cents) }}</th></tr></table>
@if($invoice->kind === 'invoice')<table class="print-lines print-totals">
@foreach($invoice->payments as $payment)
<tr><td>{{ \App\Models\Invoice::paymentLabel($payment) }}</td><td class="text-end">{{ $m($payment['cents']) }}</td></tr>
@if($payment['tendered_cents'] ?? null)<tr><td>&nbsp; Entregue</td><td class="text-end">{{ $m($payment['tendered_cents']) }}</td></tr><tr><td>&nbsp; Troco</td><td class="text-end">{{ $m($payment['change_cents']) }}</td></tr>@endif
@endforeach
<tr><th>{{ $invoice->unpaid() > 0 ? 'Por pagar' : 'Pago' }}</th><th class="text-end">{{ $m($invoice->unpaid() > 0 ? $invoice->unpaid() : $invoice->paid_cents) }}</th></tr>
@if($invoice->due_on)<tr><td>Vencimento</td><td class="text-end">{{ $invoice->due_on->format('d/m/Y') }}</td></tr>@endif</table>@endif
<p class="text-center mt-2 mb-0">{{ $invoice->priceNote() }}<br>Processada por computador @if($invoice->authorization)<br>Autorização: {{ $invoice->authorization }}@endif</p>
@unless($invoice->live)<p class="print-mark mt-2">*** ENSAIO - SEM VALOR FISCAL ***</p>@endunless
