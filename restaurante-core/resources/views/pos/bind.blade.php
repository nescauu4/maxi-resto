@extends('pos.layout')
@section('heading','Vincular este POS')
@section('pos-content')
<section class="workspace-card mx-auto" style="max-width:620px">
@if($revoked ?? false)<p class="alert alert-warning">A vinculação anterior já não é válida. Introduza uma credencial ativa emitida no ADM.</p>@endif
<h2 class="h5">Identifique o terminal</h2><p class="text-secondary">Introduza a credencial emitida no ADM para este dispositivo POS. A conta do funcionário continua a definir as permissões.</p>
<form method="post" action="{{ route('pos.bind') }}">@csrf
<label class="form-label" for="terminal-secret">Credencial do dispositivo</label><input class="form-control" type="password" id="terminal-secret" name="terminal_secret" autocomplete="off" minlength="64" maxlength="64" required>
<button class="btn btn-dark mt-3">Vincular terminal</button></form>
</section>
@endsection

