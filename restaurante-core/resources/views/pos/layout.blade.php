<!doctype html>
<html lang="pt-MZ">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('heading', 'Balcão') · POS</title>
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
@php
    // Touch POS shell (DEC-023): one dark bar with the sections, the active one marked; the page below fills the screen.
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
        ['cash', 'pos.cash', 'Caixa', 'cash.read'], ['pending', 'pos.pending', 'Pendentes', 'cash.read'], ['b2b', 'pos.b2b', 'B2B', 'cash.read'],
        ['payouts', 'pos.payouts', 'Saídas', 'cash.read'], ['catalog', 'pos.catalog', 'Catálogo', null]];
@endphp
<body class="pos-body @yield('pos-body-class')">
<header class="pos-bar">
    <a class="pos-brand" href="{{ route('pos.index') }}"><span class="pos-brand-mark" aria-hidden="true">P</span><span class="pos-brand-name">Ponto de venda</span></a>
    <nav class="pos-tabs" aria-label="Secções do POS">
        @foreach($sections as [$key, $route, $label, $permission])
            @if($permission === null || auth()->user()->can($permission))
                <a class="pos-tab {{ $tab === $key ? 'active' : '' }}" href="{{ route($route) }}" @if($tab === $key) aria-current="page" @endif>@include('pos.icon', ['name' => $key])<span>{{ $label }}</span></a>
            @endif
        @endforeach
    </nav>
    <div class="pos-bar-end">
        <details class="pos-trial"><summary>Ensaio</summary><p><strong>Modo ensaio.</strong> Vendas e correções internas, sem emissão fiscal. O stock só se move depois de o gerente o ativar no ERP. Pagamento na entrega ainda não está disponível.</p></details>
        <span class="pos-user" title="{{ auth()->user()->name }}"><span class="pos-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span><span class="pos-user-name">{{ auth()->user()->name }}</span></span>
        <form method="post" action="{{ route('logout') }}" data-logout>@csrf<button class="pos-icon-button" title="Sair">@include('pos.icon', ['name' => 'logout'])<span class="visually-hidden">Sair</span></button></form>
    </div>
</header>
<main class="pos-main" id="conteudo">
    @if(session('status'))<div class="pos-toast" role="status">@include('pos.icon', ['name' => 'check'])<span>{{ session('status') }}</span></div>@endif
    @if($errors->any())<div class="alert alert-danger pos-errors" role="alert"><strong>Verifique os dados.</strong><ul class="mb-0 mt-2">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @hasSection('pos-fill')
        <h1 class="visually-hidden">@yield('heading', 'Balcão')</h1>
        @yield('pos-content')
    @else
        <div class="pos-page"><h1 class="pos-page-title">@yield('heading', 'Balcão')</h1>@yield('pos-content')</div>
    @endif
</main>
</body>
</html>
