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
<header class="border-bottom bg-white">
    <nav class="container d-flex align-items-center justify-content-between py-3 gap-3" aria-label="Navegação principal">
        <a href="{{ url('/') }}" class="brand">Sistema de Restaurante</a>
        @auth
        <div class="d-flex align-items-center gap-3 flex-wrap">
            <span class="text-secondary small">{{ auth()->user()->name }}</span>
            <form method="post" action="{{ route('logout') }}" data-logout>@csrf<button class="btn btn-outline-secondary btn-sm">Sair</button></form>
        </div>
        @endauth
    </nav>
</header>
<main class="container py-5" id="conteudo">
    @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert"><strong>Verifique os dados.</strong><ul class="mb-0 mt-2">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @yield('content')
</main>
<footer class="container border-top py-3 text-secondary small">Sistema de Restaurante · MZN · Africa/Maputo</footer>
</body>
</html>

