{{-- Manager authorisation that is only needed in some cases (shortage, loss). Filled only when the operation asks for it. --}}
<details class="approval" @if($errors->has('manager_username') || $errors->has('reason') || ($expanded ?? false)) open @endif>
<summary>@include('ui.icon', ['name' => 'LockKeyhole', 'size' => 15]){{ $summary }}</summary>
<p>{{ $help }}</p>
<div class="pair"><label for="{{ $prefix }}-manager">Utilizador que autoriza<input class="form-control" id="{{ $prefix }}-manager" name="manager_username" maxlength="80" autocomplete="off"></label>
<label for="{{ $prefix }}-password">Palavra-passe de quem autoriza<input class="form-control" type="password" id="{{ $prefix }}-password" name="manager_password" autocomplete="off"></label></div>
<label for="{{ $prefix }}-reason">{{ $reasonLabel ?? 'Motivo' }}<input class="form-control" id="{{ $prefix }}-reason" name="reason" maxlength="500"></label>
</details>
