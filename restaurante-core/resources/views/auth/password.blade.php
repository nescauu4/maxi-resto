@extends('layouts.app')
@section('title','Alterar palavra-passe')
@section('content')
<section class="auth-panel mx-auto">
    <h1 class="h3">Alterar palavra-passe</h1>
    <p class="text-secondary">Use uma frase com pelo menos 12 caracteres.</p>
    <form method="post" action="{{ route('password.update') }}">
        @csrf @method('PUT')
        @unless(session('recovery_authenticated'))
        <label class="form-label" for="current_password">Palavra-passe atual</label><input class="form-control mb-3" id="current_password" name="current_password" type="password" autocomplete="current-password" required>
        @endunless
        <label class="form-label" for="password">Nova palavra-passe</label><input class="form-control mb-3" id="password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="128" required>
        <label class="form-label" for="password_confirmation">Confirmar nova palavra-passe</label><input class="form-control mb-4" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="128" required>
        <button class="btn btn-dark w-100">Guardar palavra-passe</button>
    </form>
</section>
@endsection

