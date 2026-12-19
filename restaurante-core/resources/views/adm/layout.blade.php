@extends('layouts.app')
@section('content')
<div class="adm-shell">
    <aside class="adm-sidebar">
        <p class="eyebrow mb-3">ADMINISTRAÇÃO</p>
        <nav aria-label="Administração" class="nav flex-column gap-1">
            <a class="nav-link {{ request()->routeIs('adm.index')?'active':'' }}" href="{{ route('adm.index') }}">Visão geral</a>
            @can('identity.users.manage')<a class="nav-link {{ request()->routeIs('adm.users.*')?'active':'' }}" href="{{ route('adm.users.index') }}">Equipa e acessos</a>@endcan
            @can('settings.manage')
            <a class="nav-link {{ request()->is('adm/installation/halls*')?'active':'' }}" href="{{ route('adm.installation.index','halls') }}">Salões</a>
            <a class="nav-link {{ request()->is('adm/installation/tables*')?'active':'' }}" href="{{ route('adm.installation.index','tables') }}">Mesas</a>
            <a class="nav-link {{ request()->routeIs('adm.qr.*')?'active':'' }}" href="{{ route('adm.qr.index') }}">QR das mesas</a>
            <a class="nav-link {{ request()->is('adm/installation/zones*')?'active':'' }}" href="{{ route('adm.installation.index','zones') }}">Zonas de entrega</a>
            <a class="nav-link {{ request()->is('adm/installation/locations*')?'active':'' }}" href="{{ route('adm.installation.index','locations') }}">Locais de stock</a>
            @endcan
            @can('devices.manage')<a class="nav-link {{ request()->is('adm/installation/devices*')?'active':'' }}" href="{{ route('adm.installation.index','devices') }}">Dispositivos</a>
            <a class="nav-link {{ request()->routeIs('adm.printers.*')?'active':'' }}" href="{{ route('adm.printers.index') }}">Impressoras</a>@endcan
            @can('signage.manage')<a class="nav-link {{ request()->routeIs('adm.tvs.*')?'active':'' }}" href="{{ route('adm.tvs.index') }}">TVs</a>@endcan
            @can('settings.manage')<a class="nav-link {{ request()->routeIs('adm.settings*')?'active':'' }}" href="{{ route('adm.settings') }}">Configurações</a>@endcan
            @can('audit.read')<a class="nav-link {{ request()->routeIs('adm.audit.*')?'active':'' }}" href="{{ route('adm.audit.index') }}">Auditoria</a>@endcan
            @can('settings.manage')<a class="nav-link {{ request()->routeIs('adm.diagnosis')?'active':'' }}" href="{{ route('adm.diagnosis') }}">Diagnóstico</a>@endcan
        </nav>
        <div class="small text-secondary mt-4 border-top pt-3">{{ auth()->user()->establishment->name }}<br>MZN · Africa/Maputo</div>
    </aside>
    <section class="adm-content" aria-labelledby="page-title">
        <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap mb-4">
            <div><h1 class="h3 mb-2" id="page-title">@yield('heading')</h1><p class="text-secondary mb-0">@yield('description')</p></div>
            @yield('actions')
        </div>
        @yield('adm-content')
    </section>
</div>
@endsection

