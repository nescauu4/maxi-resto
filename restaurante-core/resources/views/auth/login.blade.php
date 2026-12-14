@extends('layouts.app')
@section('title','Entrar · Sistema de Restaurante')
@section('content')
<section class="auth-panel mx-auto" aria-labelledby="login-title">
    <p class="eyebrow">ACESSO DA EQUIPA</p>
    <h1 id="login-title" class="h3 mb-2">Bem-vindo</h1>
    <p class="text-secondary mb-4">Entre com a sua conta de funcionário.</p>
    <form method="post" action="{{ route('login.store') }}">
        @csrf
        <div class="mb-3"><label for="username" class="form-label">Utilizador</label><input class="form-control form-control-lg" id="username" name="username" value="{{ old('username') }}" autocomplete="username" maxlength="80" required autofocus></div>
        <div class="mb-4"><label for="password" class="form-label">Palavra-passe</label><input type="password" class="form-control form-control-lg" id="password" name="password" autocomplete="current-password" maxlength="255" required></div>
        <button class="btn btn-dark btn-lg w-100">Entrar</button>
    </form>
    <p class="text-secondary small mt-4 mb-0">Para recuperar o acesso, contacte o administrador do restaurante.</p>
</section>
@endsection

