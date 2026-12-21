@extends('layouts.app')
@section('title','Entrar · Sistema de Restaurante')
@section('bare', true)
@section('content')
<main class="login-shell ds" id="conteudo">
    <aside class="login-aside">
        <div class="app-id"><span class="app-icon">@include('ui.icon', ['name' => 'home'])</span><div><strong>Sistema de Restaurante</strong></div></div>
        <div class="stack">
            <div class="shape">@include('ui.icon', ['name' => 'meal', 'class' => 'icon-lg'])</div>
            <h1>Acesso da<br>equipa</h1>
            <p class="location">MZN · Africa/Maputo</p>
        </div>
        <div class="layout-row"><span class="badge badge-green">modo ensaio</span><span class="location small">Servidor local do restaurante</span></div>
    </aside>
    <section class="login-main" aria-labelledby="login-title">
        <form class="login-form" method="post" action="{{ route('login.store') }}">
            @csrf
            <div class="stack-sm"><h2 id="login-title">Bem-vindo</h2><p class="muted">Entre com a sua conta de funcionário.</p></div>
            @if(session('status'))<div class="alert alert-success" role="status">@include('ui.icon', ['name' => 'check'])<div>{{ session('status') }}</div></div>@endif
            @if($errors->any())<div class="alert alert-error" role="alert">@include('ui.icon', ['name' => 'warn'])<div>@foreach($errors->all() as $error)<span class="d-block">{{ $error }}</span>@endforeach</div></div>@endif
            <div class="field"><label for="username">Utilizador</label><input class="input form-control" id="username" name="username" value="{{ old('username') }}" placeholder="Introduza o utilizador" autocomplete="username" maxlength="80" required autofocus @if($errors->any()) aria-invalid="true" @endif></div>
            <div class="field"><label for="password">Palavra-passe</label><input type="password" class="input form-control" id="password" name="password" placeholder="Introduza a palavra-passe" autocomplete="current-password" maxlength="255" required></div>
            <button class="btn btn-primary">Entrar @include('ui.icon', ['name' => 'forward'])</button>
            <p class="small muted">Para recuperar o acesso, contacte o administrador do restaurante.</p>
        </form>
    </section>
</main>
@endsection
