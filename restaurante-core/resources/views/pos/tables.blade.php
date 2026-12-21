@extends('pos.layout')
@section('heading', 'Mesas')
@section('pos-content')
@if($qrWaiting || $callsWaiting)<div class="alert alert-warning d-flex justify-content-between align-items-center gap-2" role="status"><span>@if($qrWaiting)<strong>{{ $qrWaiting }}</strong> pedido{{ $qrWaiting > 1 ? 's' : '' }} do cliente (QR) por aprovar.@endif @if($callsWaiting)<strong>{{ $callsWaiting }}</strong> chamada{{ $callsWaiting > 1 ? 's' : '' }} de clientes sem resposta.@endif</span><a class="btn btn-dark btn-sm" href="{{ route('mvl.index') }}">Atender no MVL</a></div>@endif
<div class="row g-4">
<div class="col-lg-9">
<p class="pos-legend"><span class="pos-dot pos-dot-free"></span>Livre <span class="pos-dot pos-dot-busy"></span>Ocupada <span class="pos-dot pos-dot-bill"></span>Conta pedida <span class="pos-dot pos-dot-ready"></span>Pronto na cozinha</p>
@forelse($halls as $hall)
<section class="mb-4"><h2 class="h5">{{ $hall->name }}</h2><div class="pos-tables">
@foreach($hall->tables as $table)
@php($account = isset($occupied[$table->id]) ? ($accounts[$occupied[$table->id]] ?? null) : null)
@if($account)
@php($readyCount = $ready[$account->id] ?? 0)
<a class="pos-table {{ $account->billPending() ? 'pos-table-bill' : 'pos-table-busy' }}" href="{{ route('pos.tables.show', $account->id) }}" data-table="{{ $table->code }}">
<span class="pos-table-name">{{ $table->name }}</span>
<span class="pos-table-total">Por cobrar: {{ \App\Support\Money::display($account->items->sum(fn ($item) => $item->remainingCents())) }}</span>
<span class="pos-table-meta">#{{ $account->id }} · {{ $account->opened_at->timezone('Africa/Maputo')->format('H:i') }}@if($account->guests) · {{ $account->guests }} {{ $account->guests === 1 ? 'pessoa' : 'pessoas' }}@endif</span>
<span class="pos-table-badges">@if($account->billPending())<span class="pos-badge pos-badge-bill">Conta pedida</span>@else<span class="visually-hidden">Ocupada</span>@endif @if($readyCount)<span class="pos-badge pos-badge-ready">{{ $readyCount }} pronto{{ $readyCount > 1 ? 's' : '' }} na cozinha</span>@endif</span></a>
@else
@can('orders.create')
<form method="post" action="{{ route('pos.command', 'table-open') }}" data-table="{{ $table->code }}">@include('pos.key')<input type="hidden" name="tables[]" value="{{ $table->id }}">
<button class="pos-table pos-table-free"><span class="pos-table-name">{{ $table->name }}</span><span class="pos-table-meta">Livre{{ $table->capacity ? ' · '.$table->capacity.' lugares' : '' }}</span><span class="pos-table-open">@include('pos.icon', ['name' => 'plus'])Abrir</span></button></form>
@else
<div class="pos-table pos-table-free" data-table="{{ $table->code }}"><span class="pos-table-name">{{ $table->name }}</span><span class="pos-table-meta">Livre{{ $table->capacity ? ' · '.$table->capacity.' lugares' : '' }}</span></div>
@endcan
@endif
@endforeach
@if($hall->tables->isEmpty())<p class="text-secondary">Sem mesas ativas neste salão.</p>@endif
</div></section>
@empty
<p class="text-secondary">Não existem salões ativos. O administrador configura salões e mesas no ADM.</p>
@endforelse
</div>
<aside class="col-lg-3">
@can('orders.create')
<section class="workspace-card"><h2 class="h5">Juntar mesas</h2><p class="small text-secondary">Toque numa mesa livre para a abrir. Para várias mesas no mesmo atendimento, escolha-as aqui.</p>
@php($free = $halls->flatMap(fn ($hall) => $hall->tables)->reject(fn ($table) => isset($occupied[$table->id])))
@if($free->isEmpty())<p class="text-secondary mb-0">Não há mesas livres.</p>
@else
<form method="post" action="{{ route('pos.command', 'table-open') }}">@include('pos.key')
<fieldset><legend class="form-label fs-6">Mesas livres</legend>
<div class="d-flex flex-wrap gap-2 mb-3">@foreach($free as $table)<label class="btn btn-outline-secondary btn-sm"><input class="form-check-input me-1" type="checkbox" name="tables[]" value="{{ $table->id }}">{{ $table->name }}</label>@endforeach</div></fieldset>
<label class="form-label" for="guests">Número de pessoas (opcional)</label><input class="form-control" id="guests" name="guests" inputmode="numeric" pattern="[0-9]*">
<p class="small text-secondary mt-2">Informativo: não condiciona a cobrança.</p>
<button class="btn btn-dark w-100 mt-2">Abrir atendimento</button></form>
@endif
</section>
@endcan
<section class="workspace-card mt-4"><h2 class="h6">Atendimentos abertos</h2>
@forelse($accounts as $account)<a class="d-block py-1" href="{{ route('pos.tables.show', $account->id) }}">#{{ $account->id }} · {{ $account->label() }}</a>
@empty<p class="small text-secondary mb-0">Nenhum atendimento aberto.</p>@endforelse
</section>
</aside>
</div>
@endsection
