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
{{-- Simple pages without a menu (errors, device binding): white bar and one panel, with the design's components. --}}
<div class="classic plainPage">
    <header class="cap"><a class="emblem" href="{{ url('/') }}" aria-label="Página inicial">{{ mb_strtoupper(mb_substr(auth()->user()?->establishment?->name ?? 'R', 0, 1)) }}</a><div class="capTitle">{{ auth()->user()?->establishment?->name ?? 'Sistema de Restaurante' }}</div>
        @auth<div class="capRight">@rehearsal<span class="demo">Modo ensaio @include('ui.icon', ['name' => 'Clock3', 'size' => 33])</span>@endrehearsal<form method="post" action="{{ route('logout') }}" data-logout>@csrf<button class="btn basic">Sair</button></form></div>@endauth</header>
    <main class="stageArea" id="conteudo">
        @include('ui.messages')
        @yield('content')
    </main>
</div>
@endif
</body>
</html>
