<fieldset class="approval">
<legend>@include('ui.icon', ['name' => 'LockKeyhole', 'size' => 15])Autorização do {{ $approvalLabel ?? 'gerente' }}</legend>
<p>O responsável deve rever os valores desta operação e confirmar com o seu próprio acesso.</p>
<div class="pair"><label for="{{ $prefix }}-manager">Utilizador que autoriza<input class="form-control" id="{{ $prefix }}-manager" name="manager_username" maxlength="80" autocomplete="off" required></label>
<label for="{{ $prefix }}-password">Palavra-passe de quem autoriza<input class="form-control" type="password" id="{{ $prefix }}-password" name="manager_password" autocomplete="off" required></label></div>
<label for="{{ $prefix }}-reason">{{ $reasonLabel ?? 'Motivo / origem ou destino do dinheiro' }}<input class="form-control" id="{{ $prefix }}-reason" name="reason" minlength="5" maxlength="500" required></label>
</fieldset>
