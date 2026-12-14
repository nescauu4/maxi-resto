<fieldset class="confirmation-box mt-3">
<legend class="h6">Autorização do {{ $approvalLabel ?? 'gerente' }}</legend>
<p class="small text-secondary">O responsável deve rever os valores desta operação e confirmar com o seu próprio acesso.</p>
<div class="row g-3">
<div class="col-md-6"><label class="form-label" for="{{ $prefix }}-manager">Utilizador que autoriza</label><input class="form-control" id="{{ $prefix }}-manager" name="manager_username" maxlength="80" autocomplete="off" required></div>
<div class="col-md-6"><label class="form-label" for="{{ $prefix }}-password">Palavra-passe de quem autoriza</label><input class="form-control" type="password" id="{{ $prefix }}-password" name="manager_password" autocomplete="off" required></div>
<div class="col-12"><label class="form-label" for="{{ $prefix }}-reason">{{ $reasonLabel ?? 'Motivo / origem ou destino do dinheiro' }}</label><input class="form-control" id="{{ $prefix }}-reason" name="reason" minlength="5" maxlength="500" required></div>
</div></fieldset>

