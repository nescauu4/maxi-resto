{{-- Receipt printing on the sale page (RN-22): original first, identified reprints after. --}}
@php($pendingPrint = $prints->first(fn ($job) => in_array($job->state, ['pending', 'uncertain'], true)))
@php($needsReason = $prints->contains('state', 'printed'))
<section class="workspace-card mb-4" data-receipt><h2 class="h5">Comprovativo</h2>
<p class="small text-secondary">Comprovativo interno, não fiscal. Imprime pelo navegador até a impressora ser ensaiada.</p>
@foreach($prints as $job)<div class="small border-top py-1">{{ $job->label() }} · {{ \App\Models\PrintJob::STATES[$job->state] }} · {{ $job->requested_at->timezone('Africa/Maputo')->format('d/m H:i') }}@if($job->reason) · {{ $job->reason }}@endif</div>@endforeach
@can('sales.confirm')
@if($pendingPrint)
<a class="btn btn-outline-dark w-100 mt-2" href="{{ route('pos.print', $pendingPrint) }}">{{ $pendingPrint->state === 'pending' ? 'Confirmar resultado da impressão' : 'Verificar impressão incerta' }}</a>
@else
<form method="post" action="{{ route('pos.command', 'print') }}" class="mt-2">@include('pos.key')<input type="hidden" name="document_type" value="sale_receipt"><input type="hidden" name="document_id" value="{{ $sale->id }}">
@if($needsReason)<label class="form-label small" for="reprint-reason">Motivo da reimpressão</label><input class="form-control form-control-sm mb-2" id="reprint-reason" name="reason" minlength="5" maxlength="500" required>@endif
<button class="btn btn-outline-dark w-100">{{ $needsReason ? 'Reimprimir comprovativo' : 'Imprimir comprovativo' }}</button></form>
@endif
@endcan
</section>
