@extends('pos.layout')
@section('heading', 'Mesas')
@section('ds', true)
@php
    $allTables = $halls->flatMap(fn ($hall) => $hall->tables);
    $free = $allTables->reject(fn ($table) => isset($occupied[$table->id]));
    $billCount = $accounts->filter(fn ($account) => $account->billPending())->count();
    $readyTotal = collect($ready)->sum();
@endphp
@section('subheading', now('Africa/Maputo')->format('d/m/Y H:i'))
@can('orders.create')
@section('page-actions')<a class="btn btn-secondary" href="#juntar">@include('ui.icon', ['name' => 'tables'])Juntar mesas</a>@endsection
@endcan
@section('pos-content')
@if($qrWaiting || $callsWaiting)
<div class="alert alert-warn mb-4" role="status">@include('ui.icon', ['name' => 'warn'])<div class="grow">@if($qrWaiting)<strong>{{ $qrWaiting }} pedido{{ $qrWaiting > 1 ? 's' : '' }} do cliente (QR) por aprovar.</strong>@endif @if($callsWaiting)<strong>{{ $callsWaiting }} chamada{{ $callsWaiting > 1 ? 's' : '' }} de clientes sem resposta.</strong>@endif</div><a class="btn btn-secondary btn-sm" href="{{ route('mvl.index') }}">Atender no MVL</a></div>
@endif
<div class="table-layout">
<section>
    <div class="legend">
        <span class="badge badge-green">{{ $free->count() }} {{ $free->count() === 1 ? 'livre' : 'livres' }}</span>
        <span class="badge badge-amber">{{ $accounts->count() - $billCount }} {{ $accounts->count() - $billCount === 1 ? 'ocupada' : 'ocupadas' }}</span>
        <span class="badge badge-purple">{{ $billCount }} {{ $billCount === 1 ? 'conta pedida' : 'contas pedidas' }}</span>
        <span class="badge badge-blue">{{ $readyTotal }} {{ $readyTotal === 1 ? 'pronto' : 'prontos' }} na cozinha</span>
    </div>
    @forelse($halls as $hall)
    <div class="room-label"><h2>{{ $hall->name }}</h2><small class="muted">{{ $hall->tables->count() }} {{ $hall->tables->count() === 1 ? 'mesa' : 'mesas' }}</small></div>
    @if($hall->tables->isEmpty())<p class="muted">Sem mesas ativas neste salão.</p>@endif
    <div class="table-grid">
        @foreach($hall->tables as $table)
        @php($account = isset($occupied[$table->id]) ? ($accounts[$occupied[$table->id]] ?? null) : null)
        @if($account)
        @php($readyCount = $ready[$account->id] ?? 0)
        <a class="table-tile {{ $account->billPending() ? 'bill' : 'occupied' }}" href="{{ route('pos.tables.show', $account->id) }}" data-table="{{ $table->code }}">
            <span class="table-label"><strong>{{ $table->name }}</strong>@include('ui.icon', ['name' => 'tables'])</span>
            <span class="status-text">{{ $account->billPending() ? 'Conta pedida' : 'Ocupada' }}</span>
            <span class="small">{{ $account->opened_at->timezone('Africa/Maputo')->format('H:i') }}@if($account->guests) · {{ $account->guests }} {{ $account->guests === 1 ? 'pessoa' : 'pessoas' }}@endif · #{{ $account->id }}</span>
            <strong>Por cobrar: {{ \App\Support\Money::display($account->items->sum(fn ($item) => $item->remainingCents())) }}</strong>
            @if($readyCount)<span class="ready">{{ $readyCount }} pronto{{ $readyCount > 1 ? 's' : '' }} na cozinha</span>@endif
        </a>
        @else
        @can('orders.create')
        <form class="table-form" method="post" action="{{ route('pos.command', 'table-open') }}" data-table="{{ $table->code }}">@include('pos.key')<input type="hidden" name="tables[]" value="{{ $table->id }}">
            <button class="table-tile" aria-label="Abrir {{ $table->name }}"><span class="table-label"><strong>{{ $table->name }}</strong>@include('ui.icon', ['name' => 'plus'])</span><span class="status-text">Livre</span><span class="muted small">{{ $table->capacity ? $table->capacity.' lugares · ' : '' }}tocar para abrir</span></button>
        </form>
        @else
        <div class="table-tile" data-table="{{ $table->code }}"><span class="table-label"><strong>{{ $table->name }}</strong></span><span class="status-text">Livre</span><span class="muted small">{{ $table->capacity ? $table->capacity.' lugares' : 'Disponível' }}</span></div>
        @endcan
        @endif
        @endforeach
    </div>
    @empty
    <div class="empty mt-4">@include('ui.icon', ['name' => 'tables'])<strong>Sem salões</strong><p>Não existem salões ativos. O administrador configura salões e mesas no ADM.</p></div>
    @endforelse
</section>
<aside class="side-detail stack">
    <section class="card">
        <header class="card-head"><h2>Atendimentos abertos</h2><span class="badge">{{ $accounts->count() }}</span></header>
        <div class="card-body stack-sm">
            @forelse($accounts as $account)
            <a class="draft-card" href="{{ route('pos.tables.show', $account->id) }}"><div class="grow"><h3>{{ $account->label() }}</h3><span class="muted small">#{{ $account->id }} · {{ $account->opened_at->timezone('Africa/Maputo')->format('H:i') }}</span></div>@if($account->billPending())<span class="badge badge-purple">Conta pedida</span>@endif</a>
            @empty
            <p class="small muted">Nenhum atendimento aberto.</p>
            @endforelse
        </div>
    </section>
    @can('orders.create')
    <section class="card" id="juntar">
        <header class="card-head"><h2>Juntar várias mesas</h2></header>
        <div class="card-body">
            <p class="small muted mb-3">Toque numa mesa livre para a abrir. Para várias mesas no mesmo atendimento, escolha-as aqui.</p>
            @if($free->isEmpty())<p class="muted">Não há mesas livres.</p>
            @else
            <form class="stack" method="post" action="{{ route('pos.command', 'table-open') }}">@include('pos.key')
                <fieldset class="stack-sm"><legend class="sr-only">Mesas livres</legend>
                    @foreach($free as $table)<label class="check"><input class="form-check-input" type="checkbox" name="tables[]" value="{{ $table->id }}"> {{ $table->name }} — livre</label>@endforeach
                </fieldset>
                <div class="field"><label for="guests">Número de pessoas (opcional)</label><input class="form-control" id="guests" name="guests" inputmode="numeric" pattern="[0-9]*"><span class="help small">Informativo: não condiciona a cobrança.</span></div>
                <button class="btn btn-primary">Abrir atendimento</button>
            </form>
            @endif
        </div>
    </section>
    @endcan
</aside>
</div>
@endsection
