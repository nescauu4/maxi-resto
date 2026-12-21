<!doctype html>
<html lang="pt-MZ">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('heading', 'Balcão') · POS</title>
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
@php
    // POS shell (DEC-024 design): dark bar with the sections, the current one marked. Pages that follow the new design
    // declare @section('ds', true) and get the design's typography; the others keep their Bootstrap layout inside .page.
    $tab = trim($__env->yieldContent('pos-tab')) ?: match (true) {
        request()->routeIs('pos.tables*') => 'tables',
        request()->routeIs('pos.channels*') => 'channels',
        request()->routeIs('pos.cash*', 'pos.closures*') => 'cash',
        request()->routeIs('pos.pending*') => 'pending',
        request()->routeIs('pos.b2b*') => 'b2b',
        request()->routeIs('pos.payouts*') => 'payouts',
        request()->routeIs('pos.catalog*', 'pos.products*') => 'catalog',
        default => 'counter',
    };
    $sections = [['counter', 'pos.index', 'Balcão', 'cash.read'], ['tables', 'pos.tables', 'Mesas', 'cash.read'], ['channels', 'pos.channels', 'Takeaway e entregas', 'cash.read'],
        ['cash', 'pos.cash', 'Caixa', 'cash.read'], ['pending', 'pos.pending', 'Pendentes', 'cash.read'], ['b2b', 'pos.b2b', 'Encomendas B2B', 'cash.read'],
        ['payouts', 'pos.payouts', 'Saídas de caixa', 'cash.read'], ['catalog', 'pos.catalog', 'Catálogo', null]];
@endphp
<body class="pos">
<header class="posbar">
    <a class="home-link" href="{{ url('/') }}" aria-label="Início">@include('ui.icon', ['name' => 'home'])</a>
    <nav class="posnav" aria-label="Secções do POS">
        @foreach($sections as [$key, $route, $label, $permission])
            @if($permission === null || auth()->user()->can($permission))
                <a href="{{ route($route) }}" @if($tab === $key) aria-current="page" @endif>@include('ui.icon', ['name' => $key]){{ $label }}</a>
            @endif
        @endforeach
    </nav>
    <div class="header-user">
        <span class="mode" title="Vendas e correções internas, sem emissão fiscal. O stock só se move depois de o gerente o ativar no ERP. Pagamento na entrega ainda não está disponível.">modo ensaio · não é fatura</span>
        <span class="user-name">{{ auth()->user()->name }}</span>
        <form method="post" action="{{ route('logout') }}" data-logout>@csrf<button class="signout">Sair</button></form>
    </div>
</header>
<main id="conteudo" class="@hasSection('ds') ds @endif @hasSection('pos-fill') sell @endif">
    @if(session('status'))<div class="pos-toast" role="status">@include('ui.icon', ['name' => 'check']){{ session('status') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger pos-errors" role="alert"><strong>Verifique os dados.</strong><ul class="mb-0 mt-2">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @hasSection('pos-fill')
        @yield('pos-content')
    @else
        <div class="page">
            <div class="page-head">
                <div><h1 class="pos-title">@yield('heading', 'Balcão')</h1>@hasSection('subheading')<p>@yield('subheading')</p>@endif</div>
                @hasSection('page-actions')<div class="layout-row">@yield('page-actions')</div>@endif
            </div>
            @yield('pos-content')
        </div>
    @endif
</main>
</body>
</html>
