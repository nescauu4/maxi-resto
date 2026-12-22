@extends('mvl.layout')
@section('heading', 'Mesas')
@section('mvl-content')
<div data-mvl-live data-url="{{ route('mvl.qr.live') }}">@include('mvl.queue')</div>
<div class="mapLegend"><span class="flag good">Livre</span><span class="flag blue">Em atendimento</span><span class="flag wait">Conta pedida</span></div>
@forelse($halls as $hall)
<section class="hall" aria-labelledby="hall-{{ $hall->id }}"><h2 id="hall-{{ $hall->id }}">{{ $hall->name }}</h2>
<div class="tables">
@foreach($hall->tables as $table)
@php($calling = $calls->where('restaurant_table_id', $table->id)->count())
@php($account = isset($occupied[$table->id]) ? ($accounts[$occupied[$table->id]] ?? null) : null)
@if($account)
@php($unsent = $account->items->filter(fn ($item) => $item->unsent()->isPositive())->count())
<a class="diningTable {{ $account->billPending() ? 'ask' : 'taken' }}" href="{{ route('mvl.tables.show', $account->id) }}" data-table="{{ $table->code }}">
<div><b>{{ $table->name }}</b>@include('ui.icon', ['name' => $account->billPending() ? 'ReceiptText' : 'Users', 'size' => 17])</div><span>#{{ $account->id }} · desde {{ $account->opened_at->timezone('Africa/Maputo')->format('H:i') }}</span>
@if($account->billPending())<span class="flag wait">Conta pedida</span>@endif
@if($ready[$account->id] ?? 0)<small>{{ $ready[$account->id] }} pronto{{ $ready[$account->id] > 1 ? 's' : '' }} para levar</small>@endif
@if($unsent)<span class="flag wait">{{ $unsent }} por enviar</span>@endif
@if($calling)<span class="flag bad">Chamada</span>@endif</a>
@else
<form method="post" action="{{ route('mvl.command', 'table-open') }}" data-mvl-form>@include('pos.key')<input type="hidden" name="table_id" value="{{ $table->id }}">
<button class="diningTable free" data-table="{{ $table->code }}"><div><b>{{ $table->name }}</b>@include('ui.icon', ['name' => 'Users', 'size' => 17])</div>
<span>Livre{{ $table->capacity ? ' · '.$table->capacity.' lugares' : '' }}</span><small>Tocar para abrir</small>@if($calling)<span class="flag bad">Chamada</span>@endif</button></form>
@endif
@endforeach
</div>
@if($hall->tables->isEmpty())<p class="none">Sem mesas ativas neste salão.</p>@endif
</section>
@empty
<section class="panel plainState">@include('ui.art', ['name' => 'box'])<h2>Não existem salões ativos</h2><p>O administrador configura salões e mesas na administração.</p></section>
@endforelse
@endsection
