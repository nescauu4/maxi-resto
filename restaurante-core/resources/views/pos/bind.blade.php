@extends('pos.layout')
@section('heading','Vincular este POS')
@section('pos-content')
<section class="panel narrow"><div class="panelTop"><h2>@include('ui.icon', ['name' => 'Monitor'])Identifique o terminal</h2></div><div class="pad">
@if($revoked ?? false)<div class="notice wait">@include('ui.icon', ['name' => 'CircleAlert'])<div>A vinculação anterior já não é válida. Introduza uma credencial ativa emitida na administração.</div></div>@endif
<form class="editForm" method="post" action="{{ route('pos.bind') }}">@csrf
<p>Introduza a credencial emitida na administração para este dispositivo POS. A conta do funcionário continua a definir as permissões.</p>
<label for="terminal-secret">Credencial do dispositivo<input class="form-control" type="password" id="terminal-secret" name="terminal_secret" autocomplete="off" minlength="64" maxlength="64" required></label>
<button class="btn mainBtn">Vincular terminal</button></form></div>
</section>
@endsection
