@extends('layouts.app')
@section('title','Alterar palavra-passe')
@section('content')
<div class="crumb"><div><a href="{{ url('/') }}">Início</a><span>/</span>Alterar palavra-passe</div></div>
<section class="panel">
    <div class="panelTop"><h1>Alterar palavra-passe</h1></div>
    <div class="pad"><form class="editForm" method="post" action="{{ route('password.update') }}">
        @csrf @method('PUT')
        <p>Use uma frase com pelo menos 12 caracteres.</p>
        @unless(session('recovery_authenticated'))
        <label for="current_password">Palavra-passe atual<input class="form-control" id="current_password" name="current_password" type="password" autocomplete="current-password" required></label>
        @endunless
        <label for="password">Nova palavra-passe<input class="form-control" id="password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="128" required></label>
        <label for="password_confirmation">Confirmar nova palavra-passe<input class="form-control" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="128" required></label>
        <div class="inline"><button class="btn mainBtn">Guardar palavra-passe</button></div>
    </form></div>
</section>
@endsection
