@extends('layouts.app')
@section('title', 'Cozinha · Sistema de Restaurante')
@section('content')
<p class="eyebrow mb-1">COZINHA</p><h1 class="h3">Vincular o ecrã de cozinha</h1>
<section class="workspace-card mt-4" style="max-width:620px">
@if($revoked ?? false)<p class="alert alert-warning">A vinculação anterior já não é válida. Introduza uma credencial ativa emitida no ADM.</p>@endif
<p class="text-secondary">Introduza a credencial emitida no ADM para o dispositivo KDS. As ações ficam registadas em nome do funcionário com sessão iniciada e deste ecrã.</p>
<form method="post" action="{{ route('kds.bind') }}">@csrf
<label class="form-label" for="display-secret">Credencial do dispositivo</label><input class="form-control" type="password" id="display-secret" name="display_secret" autocomplete="off" minlength="64" maxlength="64" required>
<button class="btn btn-dark mt-3">Vincular ecrã</button></form>
</section>
@endsection
