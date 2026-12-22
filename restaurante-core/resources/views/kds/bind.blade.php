@extends('layouts.app')
@section('title', 'Cozinha · Sistema de Restaurante')
@section('content')
<div class="heading"><div><h1>Vincular o ecrã de cozinha</h1></div></div>
<section class="panel"><div class="panelTop"><h2>@include('ui.icon', ['name' => 'Monitor'])Identifique o ecrã</h2></div><div class="pad">
@if($revoked ?? false)<div class="notice wait">@include('ui.icon', ['name' => 'CircleAlert'])<div>A vinculação anterior já não é válida. Introduza uma credencial ativa emitida na administração.</div></div>@endif
<form class="editForm" method="post" action="{{ route('kds.bind') }}">@csrf
<p>Introduza a credencial emitida na administração para o dispositivo KDS. As ações ficam registadas em nome do funcionário com sessão iniciada e deste ecrã.</p>
<label for="display-secret">Credencial do dispositivo<input class="form-control" type="password" id="display-secret" name="display_secret" autocomplete="off" minlength="64" maxlength="64" required></label>
<div class="inline"><button class="btn mainBtn">Vincular ecrã</button><a class="btn basic" href="{{ route('home') }}">Voltar ao início</a></div></form></div>
</section>
@endsection
