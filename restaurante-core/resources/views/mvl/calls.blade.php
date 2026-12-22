@if($calls->isNotEmpty())
<section class="panel" aria-labelledby="calls-title"><div class="panelTop"><h2 id="calls-title">Chamadas dos clientes · {{ $calls->count() }}</h2></div><div class="pad">
@foreach($calls as $call)
<article class="entry" data-call="{{ $call->id }}">
<div class="keyline"><strong>{{ $call->table->name }} · {{ $call->kindLabel() }} · {{ $call->created_at->timezone('Africa/Maputo')->format('H:i') }}</strong><em class="flag blue">Código {{ $call->session->code }}</em></div>
@if($call->state === 'open')
<p class="text-danger">Ninguém aceitou ainda.</p>
<form method="post" action="{{ route('mvl.command', 'call-accept') }}" data-mvl-form>@include('pos.key', ['version' => $call->version])<input type="hidden" name="call_id" value="{{ $call->id }}">
<button class="btn mainBtn w-100">Vou eu{{ $call->kind === 'bill' ? ' · avisar o caixa' : '' }}</button></form>
@else
<p>Aceite por <strong>{{ $call->acceptor?->name }}</strong> às {{ $call->accepted_at->timezone('Africa/Maputo')->format('H:i') }}.</p>
<form method="post" action="{{ route('mvl.command', 'call-done') }}" data-mvl-form>@include('pos.key', ['version' => $call->version])<input type="hidden" name="call_id" value="{{ $call->id }}">
<button class="btn basic w-100">@include('ui.icon', ['name' => 'Check'])Concluída</button></form>
@endif
</article>
@endforeach
</div></section>
@endif
