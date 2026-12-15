@if($calls->isNotEmpty())
<section class="workspace-card mb-3 border-danger" aria-labelledby="calls-title"><h2 class="h6" id="calls-title">Chamadas dos clientes · {{ $calls->count() }}</h2>
@foreach($calls as $call)
<article class="border-top pt-2 mt-2" data-call="{{ $call->id }}">
<div class="d-flex justify-content-between align-items-start gap-2"><span><strong>{{ $call->table->name }}</strong> · {{ $call->kindLabel() }} · {{ $call->created_at->timezone('Africa/Maputo')->format('H:i') }}</span>
<span class="badge text-bg-dark text-nowrap">Código {{ $call->session->code }}</span></div>
@if($call->state === 'open')
<p class="small text-danger mb-2">Ninguém aceitou ainda.</p>
<form method="post" action="{{ route('mvl.command', 'call-accept') }}" data-mvl-form>@include('pos.key', ['version' => $call->version])<input type="hidden" name="call_id" value="{{ $call->id }}">
<button class="btn btn-danger btn-lg w-100">Vou eu{{ $call->kind === 'bill' ? ' · avisar o caixa' : '' }}</button></form>
@else
<p class="small mb-2">Aceite por <strong>{{ $call->acceptor?->name }}</strong> às {{ $call->accepted_at->timezone('Africa/Maputo')->format('H:i') }}.</p>
<form method="post" action="{{ route('mvl.command', 'call-done') }}" data-mvl-form>@include('pos.key', ['version' => $call->version])<input type="hidden" name="call_id" value="{{ $call->id }}">
<button class="btn btn-outline-dark w-100">Concluída</button></form>
@endif
</article>
@endforeach
</section>
@endif
