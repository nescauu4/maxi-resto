@extends('layouts.app')
@section('title', 'Cozinha · Sistema de Restaurante')
@section('bare', true)
@section('content')
@php($house = auth()->user()->establishment->name)
@php($active = $tickets->whereIn('state', ['pending', 'preparing', 'ready'])->count())
@php($waiting = $tickets->where('state', 'ready')->count())
<div class="kitchen">
    <header class="kHead">
        <button type="button" class="tool" data-open="menu-cozinha" aria-label="Menu da cozinha" title="Menu da cozinha">@include('ui.icon', ['name' => 'Menu'])</button>
        <h1><span>{{ mb_strtoupper($house) }}</span> PEDIDOS</h1>
        <nav aria-label="Filas">
            <button type="button" class="btn kTab selected" data-kds-view="queue" aria-pressed="true">@include('ui.icon', ['name' => 'Timer'])Ativos<span data-kds-count="queue">{{ $active }}</span></button>
            <button type="button" class="btn kTab" data-kds-view="ready" aria-pressed="false">@include('ui.icon', ['name' => 'Bike'])Por entregar<span data-kds-count="ready">{{ $waiting }}</span></button>
        </nav>
        <button type="button" class="btn stationBtn" data-open="estacao">@include('ui.icon', ['name' => 'ChevronDown']){{ $device->name }}</button>
    </header>
    <main class="kMain" id="conteudo">
        @include('ui.messages')
        <p class="kStatus" data-kds-status aria-live="polite">Atualiza sozinho a cada 10 segundos.</p>
        <div data-kds-board-wrapper data-kds-url="{{ route('kds.board') }}" data-view="queue">@include('kds.board')</div>
    </main>
</div>
<x-drawer id="menu-cozinha" :title="$device->name" side="left" class="chefDrawer">
    <nav class="stationLinks" aria-label="Menu da cozinha">
        <p>{{ $house }}</p><small>Gestão</small>
        <button type="button" class="btn active" data-kds-view="queue" data-close>@include('ui.icon', ['name' => 'Timer'])Pedidos</button>
        <button type="button" class="btn" data-kds-view="ready" data-close>@include('ui.icon', ['name' => 'Bike'])Por entregar</button>
        <button type="button" class="btn" data-open="estacao">@include('ui.icon', ['name' => 'Settings'])Definições</button>
        <small>Sessão</small>
        <a class="btn" href="{{ route('home') }}">@include('ui.icon', ['name' => 'LayoutGrid'])Início</a>
        <form method="post" action="{{ route('logout') }}" data-logout>@csrf<button class="btn">@include('ui.icon', ['name' => 'LogOut'])Terminar sessão</button></form>
        <footer><button type="button" class="btn" data-kds-sound aria-pressed="false">@include('ui.icon', ['name' => 'Volume2'])<span data-kds-sound-label>Ativar som</span></button>
        <button type="button" class="btn" data-kds-sound-test>@include('ui.icon', ['name' => 'BellRing'])Testar som</button></footer>
    </nav>
</x-drawer>
<x-drawer id="estacao" title="Estação">
    <dl class="details"><div><dt>Ecrã</dt><dd>{{ $device->name }} ({{ $device->code }})</dd></div><div><dt>Impressora</dt><dd>{{ $printer?->name ?? 'Impressão no navegador' }}</dd></div><div><dt>Funcionário</dt><dd>{{ auth()->user()->name }}</dd></div></dl>
    <p class="none">«Confirmar preparação» marca o início do pedido e, com o stock automático ativo, desconta uma vez os ingredientes da receita. Marcar pronto e entregar não descontam de novo. Se faltar stock, o pedido só começa com a autorização do gerente.</p>
    <form method="post" action="{{ route('kds.unbind') }}">@csrf @method('delete')<button class="btn basic w-100">Desvincular ecrã</button></form>
</x-drawer>
@endsection
