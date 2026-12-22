@extends('layouts.app')
@section('title','Entrar · Sistema de Restaurante')
@section('bare', true)
@section('content')
<main class="entrance classic" id="conteudo">
    <aside class="entranceSide">
        <div><span class="emblem" aria-hidden="true">R</span><h1>Sistema de Restaurante</h1><p>Gestão, ponto de venda, mesas e cozinha.</p></div>
        @include('ui.art', ['name' => 'chef', 'size' => 340])
        <p class="fine">MZN · Africa/Maputo · Servidor local do restaurante</p>
    </aside>
    <section class="entranceMain" aria-labelledby="login-title">
        <form class="panel" method="post" action="{{ route('login.store') }}">
            @csrf
            <div class="panelTop"><h2 id="login-title">Entrar</h2>@rehearsal<span class="flag wait">Modo ensaio</span>@endrehearsal</div>
            <div class="pad"><div class="editForm">
            @if(session('status'))<div class="notice good" role="status">@include('ui.icon', ['name' => 'CircleCheck'])<div>{{ session('status') }}</div></div>@endif
            @if($errors->any())<div class="notice bad" role="alert">@include('ui.icon', ['name' => 'CircleAlert'])<div>@foreach($errors->all() as $error)<span class="d-block">{{ $error }}</span>@endforeach</div></div>@endif
            <label for="username">Utilizador<input class="form-control" id="username" name="username" value="{{ old('username') }}" autocomplete="username" maxlength="80" required autofocus @if($errors->any()) aria-invalid="true" @endif></label>
            <label for="password">Palavra-passe<input type="password" class="form-control" id="password" name="password" autocomplete="current-password" maxlength="255" required></label>
            <button class="btn mainBtn">@include('ui.icon', ['name' => 'LogIn'])Entrar</button>
            <p>Para recuperar o acesso, contacte o administrador do restaurante.</p>
            </div></div>
        </form>
    </section>
</main>
@endsection
