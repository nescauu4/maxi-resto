@extends('mvl.layout')
@section('heading', 'Mesas')
@section('mvl-content')
<div data-mvl-live data-url="{{ route('mvl.qr.live') }}">@include('mvl.queue')</div>
@forelse($halls as $hall)
<section class="mb-4" aria-labelledby="hall-{{ $hall->id }}"><h2 class="h6 text-secondary" id="hall-{{ $hall->id }}">{{ $hall->name }}</h2>
<div class="row g-2">
@foreach($hall->tables as $table)
@php($calling = $calls->where('restaurant_table_id', $table->id)->count())
@php($account = isset($occupied[$table->id]) ? ($accounts[$occupied[$table->id]] ?? null) : null)
<div class="col-6">
@if($account)
@php($unsent = $account->items->filter(fn ($item) => $item->unsent()->isPositive())->count())
<a class="mvl-table workspace-card d-block text-decoration-none text-dark h-100" href="{{ route('mvl.tables.show', $account->id) }}" data-table="{{ $table->code }}">
<strong class="d-block fs-5">{{ $table->name }}</strong><span class="badge text-bg-dark">Em atendimento</span>
@if($ready[$account->id] ?? 0)<span class="badge text-bg-success d-inline-block mt-1">{{ $ready[$account->id] }} pronto{{ $ready[$account->id] > 1 ? 's' : '' }} para levar</span>@endif
@if($unsent)<span class="badge text-bg-warning d-inline-block mt-1">{{ $unsent }} por enviar</span>@endif
@if($account->billPending())<span class="badge text-bg-info d-inline-block mt-1">Conta pedida</span>@endif
@if($calling)<span class="badge text-bg-danger d-inline-block mt-1">Chamada</span>@endif
<span class="d-block small text-secondary mt-1">#{{ $account->id }} · desde {{ $account->opened_at->timezone('Africa/Maputo')->format('H:i') }}</span></a>
@else
<form class="h-100" method="post" action="{{ route('mvl.command', 'table-open') }}" data-mvl-form>@include('pos.key')<input type="hidden" name="table_id" value="{{ $table->id }}">
<button class="mvl-table workspace-card w-100 h-100 text-start" data-table="{{ $table->code }}"><strong class="d-block fs-5">{{ $table->name }}</strong>
<span class="small text-secondary">Livre{{ $table->capacity ? ' · '.$table->capacity.' lugares' : '' }}</span><span class="d-block small mt-1">Tocar para abrir</span>@if($calling)<span class="badge text-bg-danger d-inline-block mt-1">Chamada</span>@endif</button></form>
@endif
</div>
@endforeach
@if($hall->tables->isEmpty())<p class="text-secondary">Sem mesas ativas neste salão.</p>@endif
</div></section>
@empty
<p class="text-secondary">Não existem salões ativos. O administrador configura salões e mesas no ADM.</p>
@endforelse
<p class="small text-secondary">Pagamentos e vendas são feitos só no caixa. Aqui pede-se a conta e acompanha-se a cozinha.</p>
<p class="small"><a href="{{ route('mvl.diagnostics') }}">Diagnóstico da ligação</a></p>
@endsection
