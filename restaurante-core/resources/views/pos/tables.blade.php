@extends('pos.layout')
@section('heading', 'Mesas')
@php
    $allTables = $halls->flatMap(fn ($hall) => $hall->tables);
    $free = $allTables->reject(fn ($table) => isset($occupied[$table->id]));
    $billCount = $accounts->filter(fn ($account) => $account->billPending())->count();
    $readyTotal = collect($ready)->sum();
@endphp
@section('page-actions')
@if($halls->count() > 1)<div class="segments" role="group" aria-label="Salões">@foreach($halls as $hall)<button type="button" class="btn choice {{ $loop->first ? 'on' : '' }}" data-hall-button="{{ $hall->id }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $hall->name }}</button>@endforeach</div>@endif
@can('orders.create')<button type="button" class="btn basic" data-open="juntar">@include('ui.icon', ['name' => 'Table2'])Juntar mesas</button>@endcan
@endsection
@section('pos-content')
@if($qrWaiting || $callsWaiting)
<div class="notice wait" role="status">@include('ui.icon', ['name' => 'BellRing'])<div>@if($qrWaiting)<strong>{{ $qrWaiting }} pedido{{ $qrWaiting > 1 ? 's' : '' }} do cliente (QR) por aprovar.</strong>@endif @if($callsWaiting)<strong>{{ $callsWaiting }} chamada{{ $callsWaiting > 1 ? 's' : '' }} de clientes sem resposta.</strong>@endif</div><a class="btn basic" href="{{ route('mvl.index') }}">Atender no MVL</a></div>
@endif
@if($allTables->isEmpty())
<section class="panel plainState">@include('ui.art', ['name' => 'box'])<h2>Não existem mesas</h2><p>{{ $halls->isEmpty() ? 'Não existem salões ativos.' : 'Os salões ainda não têm mesas ativas.' }} O administrador configura salões e mesas na administração.</p></section>
@else
<div class="roomLayout">
<section data-table-map>
    <div class="mapLegend"><span class="flag good">Livre · {{ $free->count() }}</span><span class="flag blue">Ocupada · {{ $accounts->count() - $billCount }}</span><span class="flag wait">Conta pedida · {{ $billCount }}</span>@if($readyTotal)<span class="served">{{ $readyTotal }} pronto{{ $readyTotal > 1 ? 's' : '' }} na cozinha</span>@endif</div>
    @foreach($halls as $hall)
    <div class="hall" data-hall="{{ $hall->id }}">
        @if($hall->tables->isEmpty())<p class="none">Sem mesas ativas em {{ $hall->name }}.</p>@endif
        <div class="tables">
        @foreach($hall->tables as $table)
        @php($account = isset($occupied[$table->id]) ? ($accounts[$occupied[$table->id]] ?? null) : null)
        @php($readyCount = $account ? ($ready[$account->id] ?? 0) : 0)
        <button type="button" class="diningTable {{ $account ? ($account->billPending() ? 'ask' : 'taken') : 'free' }}" data-table="{{ $table->code }}" aria-pressed="false">
            <div><b>{{ $table->name }}</b>@include('ui.icon', ['name' => $account?->billPending() ? 'ReceiptText' : 'Users', 'size' => 17])</div>
            <span>@if($account){{ $account->billPending() ? 'Conta pedida' : ($account->guests ? $account->guests.' '.($account->guests === 1 ? 'pessoa' : 'pessoas') : 'Ocupada') }} · {{ $account->opened_at->timezone('Africa/Maputo')->format('H:i') }}@else Livre @endif</span>
            @if($account)<strong>{{ \App\Support\Money::display($account->items->sum(fn ($item) => $item->remainingCents())) }}</strong>@endif
            @if($readyCount)<small>{{ $readyCount }} pronto{{ $readyCount > 1 ? 's' : '' }} na cozinha</small>@endif
        </button>
        @endforeach
        </div>
    </div>
    @endforeach
</section>
<aside class="column">
    <section class="panel roomDetail">
        @foreach($halls as $hall)
        @foreach($hall->tables as $table)
        @php($account = isset($occupied[$table->id]) ? ($accounts[$occupied[$table->id]] ?? null) : null)
        @php($readyCount = $account ? ($ready[$account->id] ?? 0) : 0)
        <div data-table-panel="{{ $table->code }}">
            <div class="panelTop"><h2>{{ $table->name }}</h2>@if($account)<span class="flag {{ $account->billPending() ? 'wait' : 'blue' }}">{{ $account->billPending() ? 'Conta pedida' : 'Ocupada' }}</span>@else<span class="flag good">Livre</span>@endif</div>
            <div class="pad">
            @if($account)
                <p>@if($account->guests){{ $account->guests }} {{ $account->guests === 1 ? 'pessoa' : 'pessoas' }} · @endif{{ $hall->name }} · #{{ $account->id }}</p>
                @if($account->tables->count() > 1)<p>Conta de {{ $account->label() }}</p>@endif
                <h3>Por cobrar: {{ \App\Support\Money::display($account->items->sum(fn ($item) => $item->remainingCents())) }}</h3>
                @if($readyCount)<p class="served">@include('ui.icon', ['name' => 'CircleCheck']){{ $readyCount }} pronto{{ $readyCount > 1 ? 's' : '' }} na cozinha</p>@endif
                <a class="btn mainBtn" href="{{ route('pos.tables.show', $account->id) }}">@include('ui.icon', ['name' => 'Plus'])Adicionar produtos</a>
                <a class="btn basic" href="{{ route('pos.tables.show', $account->id) }}#atendimento">@include('ui.icon', ['name' => 'ReceiptText'])Ver atendimento</a>
            @else
                <p>Mesa disponível para um novo atendimento.@if($table->capacity) {{ $table->capacity }} lugares.@endif</p>
                @can('orders.create')
                <form class="editForm" method="post" action="{{ route('pos.command', 'table-open') }}">@include('pos.key')<input type="hidden" name="tables[]" value="{{ $table->id }}">
                    <label for="guests-{{ $table->id }}">Número de pessoas (opcional)<input class="form-control" id="guests-{{ $table->id }}" name="guests" inputmode="numeric" pattern="[0-9]*"></label>
                    <button class="btn mainBtn">@include('ui.icon', ['name' => 'Plus'])Abrir atendimento</button>
                </form>
                @endcan
            @endif
            </div>
        </div>
        @endforeach
        @endforeach
    </section>
    @if($accounts->isNotEmpty())
    <section class="panel">
        <div class="panelTop"><h2>Atendimentos abertos</h2><span class="counter">{{ $accounts->count() }}</span></div>
        <div class="configRows">@foreach($accounts as $account)<a href="{{ route('pos.tables.show', $account->id) }}">@include('ui.icon', ['name' => 'ReceiptText'])<span>{{ $account->label() }} · #{{ $account->id }}</span>@if($account->billPending())<span class="flag wait">Conta pedida</span>@endif</a>@endforeach</div>
    </section>
    @endif
</aside>
</div>
@endif
@endsection
@can('orders.create')
@push('drawers')
<x-drawer id="juntar" title="Juntar várias mesas" :open="$errors->has('tables')">
    @if($free->isEmpty())<p>Não há mesas livres.</p>
    @else
    <form class="editForm" method="post" action="{{ route('pos.command', 'table-open') }}">@include('pos.key')
        <p>Escolha as mesas livres que ficam no mesmo atendimento.</p>
        @foreach($free as $table)<label class="toggleField"><input class="form-check-input" type="checkbox" name="tables[]" value="{{ $table->id }}">{{ $table->name }}</label>@endforeach
        <label for="guests">Número de pessoas (opcional)<input class="form-control" id="guests" name="guests" inputmode="numeric" pattern="[0-9]*"></label>
        <p>O número de pessoas é informativo: não condiciona a cobrança.</p>
        <button class="btn mainBtn">Abrir atendimento</button>
    </form>
    @endif
</x-drawer>
@endpush
@endcan
