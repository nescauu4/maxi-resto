{{-- Receipt printing on the sale page (RN-22): original first, identified reprints after; queued when the POS has a printer (DEV-A). --}}
@php($pendingPrint = $prints->first(fn ($job) => in_array($job->state, \App\Models\PrintJob::OPEN, true)))
@php($needsReason = $prints->contains(fn ($job) => in_array($job->state, \App\Models\PrintJob::DONE, true)))
@php($lastSent = $prints->last(fn ($job) => $job->state === 'sent'))
<section class="panel pad" data-receipt><h2>{{ $invoices->isNotEmpty() ? 'Comprovativo interno' : 'Comprovativo' }}</h2>
<p class="small text-secondary">{{ $invoices->isNotEmpty() ? 'Não substitui a fatura.' : 'Comprovativo interno, não fiscal.' }} {{ $printer ? 'Sai na impressora '.$printer->name.'.' : 'Imprime pelo navegador deste terminal.' }}</p>
@foreach($prints as $job)<div class="small border-top py-1">{{ $job->label() }} · {{ \App\Models\PrintJob::STATES[$job->state] }}@if($job->printer) ({{ $job->printer->name }})@endif · {{ $job->requested_at->timezone('Africa/Maputo')->format('d/m H:i') }}@if($job->reason) · {{ $job->reason }}@endif
@if($job->last_error && in_array($job->state, ['queued', 'failed', 'uncertain'], true))<span class="d-block text-danger">{{ $job->last_error }}</span>@endif</div>@endforeach
@can('sales.confirm')
@if($pendingPrint)
<a class="btn basic w-100 mt-2" href="{{ route('pos.print', $pendingPrint) }}">{{ ['pending' => 'Confirmar resultado da impressão', 'uncertain' => 'Verificar impressão incerta', 'queued' => 'Ver cópia na fila', 'sending' => 'Ver cópia na fila'][$pendingPrint->state] }}</a>
@else
@if($lastSent)<a class="btn linkBtn tiny px-0" href="{{ route('pos.print', $lastSent) }}">A cópia enviada não saiu? Registar</a>@endif
<form method="post" action="{{ route('pos.command', 'print') }}" class="mt-2">@include('pos.key')<input type="hidden" name="document_type" value="sale_receipt"><input type="hidden" name="document_id" value="{{ $sale->id }}">
@if($needsReason)<label class="form-label small" for="reprint-reason">Motivo da reimpressão</label><input class="form-control form-control-sm mb-2" id="reprint-reason" name="reason" minlength="5" maxlength="500" required>@endif
<button class="btn basic w-100">{{ $needsReason ? 'Reimprimir comprovativo' : 'Imprimir comprovativo' }}</button></form>
@endif
@endcan
</section>
