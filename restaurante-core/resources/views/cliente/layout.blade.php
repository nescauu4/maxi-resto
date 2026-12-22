<!doctype html>
<html lang="pt-MZ">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}"><meta name="robots" content="noindex"><meta name="theme-color" content="#06687c">
    <meta name="pwa-scope" content="{{ route('cliente.index', absolute: false) }}" data-sw="{{ route('pwa.sw') }}">
    <title>@yield('title', 'Menu da mesa')</title>
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body>
<div class="phone guest">
<header class="cashHeader">@include('ui.icon', ['name' => 'Utensils'])<b>Menu da mesa</b>@hasSection('session')<small>@yield('session')</small>@endif</header>
<main id="conteudo">
@if(session('status'))<div class="notice good" role="status">@include('ui.icon', ['name' => 'CircleCheck'])<div>{{ session('status') }}</div></div>@endif
@if(session('error'))<div class="notice bad" role="alert">@include('ui.icon', ['name' => 'CircleAlert'])<div>{{ session('error') }}</div></div>@endif
@if($errors->any())<div class="notice bad" role="alert">@include('ui.icon', ['name' => 'CircleAlert'])<div><strong>Reveja o pedido.</strong>@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div></div>@endif
@yield('content')
<p class="fine">O pagamento é feito no caixa. Os seus pedidos só vão para a cozinha depois de aprovados pelo garçom.</p>
</main>
</div>
</body>
</html>
