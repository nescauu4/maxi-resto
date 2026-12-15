<!doctype html>
<html lang="pt-MZ">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}"><meta name="robots" content="noindex">
    <meta name="pwa-scope" content="{{ route('cliente.index', absolute: false) }}" data-sw="{{ route('pwa.sw') }}">
    <title>@yield('title', 'Menu da mesa')</title>
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body>
<header class="border-bottom bg-white"><div class="container mvl-shell d-flex align-items-center justify-content-between py-3 gap-2">
<span class="brand">Menu da mesa</span>@hasSection('session')<span class="text-secondary small text-end">@yield('session')</span>@endif
</div></header>
<main class="container mvl-shell py-4" id="conteudo">
@if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
@if(session('error'))<div class="alert alert-danger" role="alert">{{ session('error') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" role="alert"><strong>Reveja o pedido.</strong><ul class="mb-0 mt-2">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@yield('content')
</main>
<footer class="container mvl-shell border-top py-3 text-secondary small">O pagamento é feito no caixa. Os seus pedidos só vão para a cozinha depois de aprovados pelo garçom.</footer>
</body>
</html>
