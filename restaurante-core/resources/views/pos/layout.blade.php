<!doctype html>
<html lang="pt-MZ">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('heading', 'Balcão') · POS</title>
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
@php
    // POS shell (DEC-025 design): thin bar with the menu button; the sections live in the left panel, as in the design.
    // Sale screens declare @section('pos-fill', true) and use the whole window; the others sit inside .roomPage.
    $sections = [['pos.index', 'Balcão', 'Monitor', ['pos.index', 'pos.orders.*', 'pos.sales.*']], ['pos.tables', 'Mesas', 'Grid2X2', ['pos.tables', 'pos.tables.*']],
        ['pos.channels', 'Takeaway e entregas', 'ShoppingBag', ['pos.channels']], ['pos.cash', 'Caixa', 'Wallet', ['pos.cash', 'pos.closures.*']],
        ['pos.pending', 'Pendentes', 'Clock3', ['pos.pending']], ['pos.b2b', 'Encomendas B2B', 'ClipboardList', ['pos.b2b', 'pos.b2b.*']], ['pos.payouts', 'Saídas de caixa', 'HandCoins', ['pos.payouts']]];
    $till = \App\Models\Device::where('establishment_id', auth()->user()->establishment_id)->find(session('pos_terminal.id'))?->name;
    // Without a valid terminal only «Balcão» opens (it asks for the credential); the other sections would be refused.
    if ($till === null || ($revoked ?? false)) {
        $sections = array_slice($sections, 0, 1);
    }
    $house = auth()->user()->establishment->name;
@endphp
<body>
<div class="operation @hasSection('pos-fill') cashSale @endif">
    <header class="cashHeader">
        <button type="button" class="tool" data-open="menu-pos" aria-label="Menu do ponto de venda" title="Menu">@include('ui.icon', ['name' => 'Menu'])</button>
        <a href="{{ route('home') }}">{{ $house }}</a>
        <small title="Vendas e correções internas, sem emissão fiscal. O stock só se move depois de o gerente o ativar no ERP. Pagamento na entrega ainda não está disponível.">{{ auth()->user()->name }}@if($till) · {{ $till }}@endif · Modo ensaio</small>
    </header>
    @hasSection('pos-fill')
    <div class="posMessages">@include('ui.messages')</div>
    @yield('pos-content')
    @else
    <main class="roomPage" id="conteudo">
        <div class="heading"><div><h1>@yield('heading', 'Balcão')</h1>@hasSection('subheading')<p>@yield('subheading')</p>@endif</div>@hasSection('page-actions')<div class="headActions">@yield('page-actions')</div>@endif</div>
        @include('ui.messages')
        @yield('pos-content')
    </main>
    @endif
</div>
<x-drawer id="menu-pos" :title="$house" side="left">
    <nav class="kMenu" aria-label="Secções do POS">
        <a class="btn" href="{{ route('home') }}">@include('ui.icon', ['name' => 'LayoutDashboard'])Gestão</a>
        @can('cash.read')
        @foreach($sections as [$route, $label, $icon, $patterns])
        <a class="btn {{ request()->routeIs(...$patterns) ? 'on' : '' }}" @if(request()->routeIs(...$patterns)) aria-current="page" @endif href="{{ route($route) }}">@include('ui.icon', ['name' => $icon]){{ $label }}</a>
        @endforeach
        @endcan
        @can('catalog.read')<a class="btn" href="{{ route('pos.catalog') }}">@include('ui.icon', ['name' => 'Package'])Catálogo</a>@endcan
        @can('kitchen.prepare')<a class="btn" href="{{ route('kds.index') }}">@include('ui.icon', ['name' => 'ChefHat'])Cozinha</a>@endcan
        <button type="button" class="btn" data-open="ajuda">@include('ui.icon', ['name' => 'CircleHelp'])Ajuda</button>
        <form method="post" action="{{ route('logout') }}" data-logout>@csrf<button class="btn">@include('ui.icon', ['name' => 'LogOut'])Sair</button></form>
    </nav>
</x-drawer>
@include('ui.help')
@stack('drawers')
</body>
</html>
