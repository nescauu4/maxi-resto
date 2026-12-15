@extends('erp.layout')
@section('heading','Cotação '.$quotation->reference())
@section('description',$quotation->customer->name.' · '.\App\Models\Quotation::TERMS[$quotation->payment_terms])
@section('actions')<a class="btn btn-outline-dark" href="{{ route('erp.b2b') }}">B2B</a>@endsection
@section('erp-content')
@php($m = fn ($c) => \App\Support\Money::display($c))
<p><span class="status-pill {{ $quotation->state==='accepted'?'status-active':'' }}">{{ $quotation->displayState() }}</span>
@if($quotation->valid_until)<span class="small text-secondary"> · válida até {{ $quotation->valid_until->format('d/m/Y') }}</span>@endif
@if($quotation->order) · <a href="{{ route('erp.orders.show',$quotation->order->id) }}">{{ $quotation->order->reference() }}</a>@endif
@if($quotation->decision_note)<span class="small text-secondary"> · {{ $quotation->decision_note }}</span>@endif</p>
@if($versions->count() > 1)<p class="small">Versões: @foreach($versions as $v)<a href="{{ route('erp.quotations.show',$v->id) }}" class="{{ $v->is($quotation)?'fw-bold':'' }}">v{{ $v->revision }} ({{ $v->displayState() }})</a>@if(! $loop->last) · @endif @endforeach</p>@endif
<div class="table-responsive list-panel mb-3"><table class="table align-middle mb-0"><thead><tr><th>Produto</th><th>Quantidade</th><th>Preço</th><th>Catálogo</th><th>Total</th></tr></thead><tbody>
@foreach($quotation->lines as $l)<tr><td>{{ $l->name }}</td><td>{{ \App\Support\Money::quantityDisplay($l->quantity) }} {{ $l->unit }}</td><td>{{ \App\Support\Money::unitDisplay($l->unit_price) }}</td>
<td class="{{ \Brick\Math\BigDecimal::of($l->unit_price)->isLessThan($l->catalog_price) ? 'text-danger' : 'text-secondary' }}">{{ \App\Support\Money::unitDisplay($l->catalog_price) }}</td><td>{{ $m($l->total_cents) }}</td></tr>@endforeach
<tr><th colspan="4">Total</th><th>{{ $m($quotation->total_cents) }}</th></tr></tbody></table></div>
@if($quotation->terms)<p class="small">Condições: {{ $quotation->terms }}</p>@endif
@if($quotation->state==='draft')
<section class="workspace-card mb-3"><h2 class="h5">Editar rascunho</h2>
<form method="post" action="{{ route('erp.command','quotation-save') }}">@include('pos.key',['version'=>$quotation->version])<input type="hidden" name="quotation_id" value="{{ $quotation->id }}">
@include('erp.quotation-fields')<button class="btn btn-dark mt-3">Guardar rascunho</button></form></section>
<section class="workspace-card mb-3"><h2 class="h5">Emitir ao cliente</h2><p class="small text-secondary">Depois de emitida, a cotação não muda: só por nova versão. A validade tem de estar preenchida.</p>
<form method="post" action="{{ route('erp.command','quotation-issue') }}">@include('pos.key',['version'=>$quotation->version])<input type="hidden" name="quotation_id" value="{{ $quotation->id }}">
@include('erp.optional-approval',['prefix'=>'price','summary'=>'Autorizar preço abaixo do catálogo (se aplicável)','help'=>'Só é pedido quando há preços abaixo do catálogo e quem emite não tem direito a alterar preços.','reasonLabel'=>'Motivo do preço especial'])
<button class="btn btn-dark mt-3">Emitir cotação</button></form></section>
@elseif($quotation->state==='issued')
<div class="row g-3">
@unless($quotation->expired())<div class="col-md-6"><section class="workspace-card h-100"><h2 class="h5">Registar aceite</h2><p class="small text-secondary">Cria a encomenda com estas quantidades, preços e condições. Só uma vez.</p>
<form method="post" action="{{ route('erp.command','quotation-accept') }}">@include('pos.key',['version'=>$quotation->version])<input type="hidden" name="quotation_id" value="{{ $quotation->id }}">
<label class="form-label" for="a-note">Aceite por (nome / documento)</label><input class="form-control" id="a-note" name="note" maxlength="300"><button class="btn btn-dark mt-3">Registar aceite</button></form></section></div>@endunless
<div class="col-md-6"><section class="workspace-card h-100"><h2 class="h5">{{ $quotation->expired() ? 'Cotação expirada' : 'Alterar ou recusar' }}</h2>
@if($quotation->revision === $versions->max('revision'))<form method="post" action="{{ route('erp.command','quotation-revise') }}" class="mb-2">@include('pos.key',['version'=>$quotation->version])<input type="hidden" name="quotation_id" value="{{ $quotation->id }}"><button class="btn btn-outline-dark">Nova versão</button></form>@endif
<form method="post" action="{{ route('erp.command','quotation-reject') }}">@include('pos.key',['version'=>$quotation->version])<input type="hidden" name="quotation_id" value="{{ $quotation->id }}"><label class="form-label small" for="r-note">Motivo da recusa</label><input class="form-control" id="r-note" name="note" maxlength="300"><button class="btn btn-outline-danger mt-2">Registar recusa</button></form></section></div>
</div>
@elseif($quotation->state==='rejected' && $quotation->revision === $versions->max('revision'))
<form method="post" action="{{ route('erp.command','quotation-revise') }}">@include('pos.key',['version'=>$quotation->version])<input type="hidden" name="quotation_id" value="{{ $quotation->id }}"><button class="btn btn-outline-dark">Nova versão</button></form>
@endif
@endsection
