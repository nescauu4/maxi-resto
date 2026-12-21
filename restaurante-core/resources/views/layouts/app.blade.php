<!doctype html>
<html lang="pt-MZ">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Sistema de Restaurante')</title>
    @vite(['resources/css/app.css','resources/js/app.js'])
    @stack('head')
</head>
<body>
@hasSection('bare')
@yield('content')
@else
<header class="app-header">
    <a class="app-id" href="{{ url('/') }}"><span class="app-icon">@include('ui.icon', ['name' => 'home'])</span><div><strong>Sistema de Restaurante</strong>@auth<small class="muted">{{ auth()->user()->establishment?->name }}</small>@endauth</div></a>
    @auth
    <div class="header-user">
        <span class="badge d-none d-sm-inline-flex">modo ensaio</span>
        <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span><strong class="d-none d-sm-inline">{{ auth()->user()->name }}</strong>
        <form method="post" action="{{ route('logout') }}" data-logout>@csrf<button class="btn btn-secondary btn-sm">Sair</button></form>
    </div>
    @endauth
</header>
<main class="container py-5" id="conteudo">
    @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert"><strong>Verifique os dados.</strong><ul class="mb-0 mt-2">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @yield('content')
</main>
<footer class="container border-top py-3 text-secondary small">Sistema de Restaurante · MZN · Africa/Maputo</footer>
@endif
</body>
</html>

