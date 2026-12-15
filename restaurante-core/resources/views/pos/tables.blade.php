@extends('pos.layout')
@section('heading', 'Mesas')
@section('pos-content')
@if($qrWaiting || $callsWaiting)<div class="alert alert-warning d-flex justify-content-between align-items-center gap-2" role="status"><span>@if($qrWaiting)<strong>{{ $qrWaiting }}</strong> pedido{{ $qrWaiting > 1 ? 's' : '' }} do cliente (QR) por aprovar.@endif @if($callsWaiting)<strong>{{ $callsWaiting }}</strong> chamada{{ $callsWaiting > 1 ? 's' : '' }} de clientes sem resposta.@endif</span><a class="btn btn-dark btn-sm" href="{{ route('mvl.index') }}">Atender no MVL</a></div>@endif
<div class="row g-4">
<div class="col-lg-8">
@forelse($halls as $hall)
<section class="mb-4"><h2 class="h5">{{ $hall->name }}</h2><div class="row g-3">
@foreach($hall->tables as $table)
@php($account = isset($occupied[$table->id]) ? ($accounts[$occupied[$table->id]] ?? null) : null)
<div class="col-6 col-md-4 col-xl-3">
@if($account)
<a class="workspace-card d-block text-decoration-none text-dark h-100" href="{{ route('pos.tables.show', $account->id) }}" data-table="{{ $table->code }}">
<strong>{{ $table->name }}</strong><span class="badge text-bg-dark ms-1">Ocupada</span>@if($account->billPending())<span class="badge text-bg-info ms-1">Conta pedida</span>@endif @if($ready[$account->id] ?? 0)<span class="badge text-bg-success ms-1">{{ $ready[$account->id] }} pronto{{ $ready[$account->id] > 1 ? 's' : '' }} na cozinha</span>@endif
<span class="d-block small mt-1">Atendimento #{{ $account->id }}@if($account->guests) · {{ $account->guests }} {{ $account->guests === 1 ? 'pessoa' : 'pessoas' }}@endif</span>
<span class="d-block small text-secondary">Por cobrar: {{ \App\Support\Money::display($account->items->sum(fn ($item) => $item->remainingCents())) }}</span></a>
@else
<div class="workspace-card h-100" data-table="{{ $table->code }}"><strong>{{ $table->name }}</strong>
<span class="d-block small text-secondary mt-1">Livre{{ $table->capacity ? ' · '.$table->capacity.' lugares' : '' }}</span></div>
@endif
</div>
@endforeach
@if($hall->tables->isEmpty())<p class="text-secondary">Sem mesas ativas neste salão.</p>@endif
</div></section>
@empty
<p class="text-secondary">Não existem salões ativos. O administrador configura salões e mesas no ADM.</p>
@endforelse
</div>
<aside class="col-lg-4">
@can('orders.create')
<section class="workspace-card"><h2 class="h5">Abrir atendimento</h2>
@php($free = $halls->flatMap(fn ($hall) => $hall->tables)->reject(fn ($table) => isset($occupied[$table->id])))
@if($free->isEmpty())<p class="text-secondary mb-0">Não há mesas livres.</p>
@else
<form method="post" action="{{ route('pos.command', 'table-open') }}">@include('pos.key')
<fieldset><legend class="form-label fs-6">Mesas livres</legend><p class="small text-secondary">Selecione mais de uma para juntar mesas no mesmo atendimento.</p>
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
