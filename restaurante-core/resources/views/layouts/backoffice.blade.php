@extends('layouts.app')
@section('bare', true)
@section('content')
@php($user = auth()->user())
@php($house = $user->establishment->name)
@php($menu = \App\Support\BackofficeMenu::for($user))
@php($roles = \Illuminate\Support\Facades\DB::table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')->where('user_id', $user->id)->where('establishment_id', $user->establishment_id)->where('roles.active', true)->orderBy('roles.name')->pluck('roles.name'))
<a class="skipLink" href="#conteudo">Saltar para o conteúdo</a>
<div class="workarea classic" data-shell>
    <aside class="rail" id="menu">
        <div class="strip">
            <a class="emblem" href="{{ route('home') }}" aria-label="Página inicial">{{ mb_strtoupper(mb_substr($house, 0, 1)) }}</a>
            @foreach(['manage' => 'GESTÃO', 'till' => 'POS', 'phone' => 'MVL', 'admin' => 'ADMIN'] as $module => $label)
            @isset($menu['modules'][$module])<a class="module {{ $menu['module'] === $module ? 'active' : '' }}" href="{{ $menu['modules'][$module] }}"><span>@include('ui.art', ['name' => $module])</span>{{ $label }}</a>@endisset
            @endforeach
        </div>
        <div class="railBody">
            <div class="restaurant"><button type="button" data-open="restaurante"><b>{{ $house }} @include('ui.icon', ['name' => 'ChevronDown', 'size' => 12])</b><small>MZN · Africa/Maputo</small></button><button type="button" class="tool" data-rail-toggle aria-label="Recolher menu" title="Recolher menu">@include('ui.icon', ['name' => 'PanelLeftClose'])</button></div>
            <nav class="menuList" aria-label="{{ ['manage' => 'Gestão', 'till' => 'Ponto de venda', 'admin' => 'Administração'][$menu['module']] }}">
                @if($menu['module'] === 'till' && $user->can('cash.read'))
                <a class="launch" href="{{ route('pos.index') }}">@include('ui.icon', ['name' => 'Monitor'])<span>Iniciar Ponto de Venda</span></a>
                <a class="launch alt" href="{{ route(session()->has('pos_terminal') ? 'pos.tables' : 'pos.index') }}">@include('ui.icon', ['name' => 'Grid2X2'])<span>Abrir gestão de mesas</span></a>
                @endif
                @foreach($menu['items'] as $item)
                @if($item['children'])
                <details class="branch" @if($item['active']) open @endif><summary class="railLink">@include('ui.icon', ['name' => $item['icon'], 'size' => 14])<span>{{ $item['label'] }}</span></summary>
                    <div class="nest">@foreach($item['children'] as $child)<a class="{{ $child['active'] ? 'current' : '' }}" @if($child['active']) aria-current="page" @endif href="{{ $child['url'] }}">{{ $child['label'] }}</a>@endforeach</div></details>
                @else
                <div class="branch"><a class="railLink {{ $item['active'] ? 'current' : '' }}" @if($item['active']) aria-current="page" @endif href="{{ $item['url'] }}">@include('ui.icon', ['name' => $item['icon'], 'size' => 14])<span>{{ $item['label'] }}</span></a></div>
                @endif
                @endforeach
            </nav>
        </div>
        @can('settings.manage')<a class="railFoot" href="{{ route('adm.settings') }}">@include('ui.icon', ['name' => 'Settings'])<span>Configurações</span></a>
        @else<a class="railFoot" href="{{ route('password.edit') }}">@include('ui.icon', ['name' => 'UserRound'])<span>A minha conta</span></a>@endcan
    </aside>
    <button type="button" class="scrim veil" data-rail-toggle aria-label="Fechar menu"></button>
    <div class="bodyPane">
        <header class="cap">
            <button type="button" class="tool unhide" data-rail-toggle aria-controls="menu" aria-label="Abrir menu" title="Abrir menu">@include('ui.icon', ['name' => 'Menu'])</button>
            <div class="capTitle">@hasSection('section')@yield('section')@else{{ $menu['parent'] ?? $menu['title'] ?? 'Início' }}@endif</div>
            <div class="capRight">
                @rehearsal<button type="button" class="demo" data-open="ajuda">Modo ensaio @include('ui.icon', ['name' => 'Clock3', 'size' => 33])</button>@endrehearsal
                <div class="rounds"><button type="button" class="tool" data-open="atalhos" aria-label="Criar e atalhos" title="Criar e atalhos">@include('ui.icon', ['name' => 'Plus'])</button><button type="button" class="tool" data-open="ajuda" aria-label="Ajuda" title="Ajuda">@include('ui.icon', ['name' => 'CircleHelp'])</button></div>
                <button type="button" class="profile" data-open="perfil"><b aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</b><span><em>{{ $user->name }} @include('ui.icon', ['name' => 'ChevronDown', 'size' => 13])</em><small>{{ $roles->implode(', ') ?: 'Sem perfil' }}</small></span></button>
            </div>
        </header>
        <main class="stageArea" id="conteudo" tabindex="-1">
            @include('ui.messages')
            @yield('stage')
        </main>
    </div>
    <div class="quickMenu"><button type="button" class="tool" data-open="atalhos" aria-label="Atalhos" title="Atalhos">@include('ui.icon', ['name' => 'LayoutGrid'])</button><button type="button" data-open="ajuda">@include('ui.icon', ['name' => 'CircleHelp', 'size' => 20])<span>AJUDA</span></button></div>
</div>
<x-drawer id="atalhos" title="Atalhos">
    <div class="kMenu">
        @foreach($menu['create'] as $link)<a class="btn" href="{{ $link['url'] }}">@include('ui.icon', ['name' => 'Plus']){{ $link['label'] }}</a>@endforeach
        <a class="btn" href="{{ route('home') }}">@include('ui.icon', ['name' => 'ChartSpline'])Início</a>
        @can('cash.read')<a class="btn" href="{{ route('pos.index') }}">@include('ui.icon', ['name' => 'Monitor'])Ponto de venda</a><a class="btn" href="{{ route(session()->has('pos_terminal') ? 'pos.tables' : 'pos.index') }}">@include('ui.icon', ['name' => 'Table2'])Gestão de mesas</a>@endcan
        @can('kitchen.prepare')<a class="btn" href="{{ route('kds.index') }}">@include('ui.icon', ['name' => 'ChefHat'])Pedidos da cozinha</a>@endcan
        @can('orders.create')<a class="btn" href="{{ route('mvl.index') }}">@include('ui.icon', ['name' => 'Smartphone'])Mesas no telemóvel</a>@endcan
        @can('catalog.read')<a class="btn" href="{{ route('pos.catalog') }}">@include('ui.icon', ['name' => 'ShoppingBag'])Catálogo de produtos</a>@endcan
        @can('adm.access')<a class="btn" href="{{ route('adm.index') }}">@include('ui.icon', ['name' => 'LayoutDashboard'])Administração</a>@endcan
    </div>
</x-drawer>
<x-drawer id="perfil" title="A minha conta">
    <dl class="details"><div><dt>Nome</dt><dd>{{ $user->name }}</dd></div><div><dt>Utilizador</dt><dd>{{ $user->username }}</dd></div><div><dt>Perfil</dt><dd>{{ $roles->implode(', ') ?: 'Sem perfil' }}</dd></div><div><dt>Restaurante</dt><dd>{{ $house }}</dd></div></dl>
    <div class="kMenu above"><a class="btn" href="{{ route('password.edit') }}">@include('ui.icon', ['name' => 'LockKeyhole'])Alterar a palavra-passe</a>
    <form method="post" action="{{ route('logout') }}" data-logout>@csrf<button class="btn">@include('ui.icon', ['name' => 'LogOut'])Sair</button></form></div>
</x-drawer>
<x-drawer id="restaurante" title="Restaurante">
    <dl class="details"><div><dt>Nome</dt><dd>{{ $house }}</dd></div>@if($user->establishment->address)<div><dt>Endereço</dt><dd>{{ $user->establishment->address }}</dd></div>@endif<div><dt>Moeda</dt><dd>MZN</dd></div><div><dt>Fuso horário</dt><dd>Africa/Maputo</dd></div><div><dt>Modo</dt><dd>Ensaio</dd></div></dl>
    @can('settings.manage')<div class="kMenu above"><a class="btn" href="{{ route('adm.settings') }}">@include('ui.icon', ['name' => 'Settings'])Configurações do restaurante</a></div>@endcan
</x-drawer>
@include('ui.help')
@endsection
