{{-- Manager authorisation that is only needed in some cases (shortage, loss). Filled only when the operation asks for it. --}}
<details class="confirmation-box mt-3" @if($errors->has('manager_username') || $errors->has('reason') || ($expanded ?? false)) open @endif>
<summary class="h6 mb-0">{{ $summary }}</summary>
<p class="small text-secondary mt-2">{{ $help }}</p>
<div class="row g-3">
<div class="col-md-6"><label class="form-label" for="{{ $prefix }}-manager">Utilizador que autoriza</label><input class="form-control" id="{{ $prefix }}-manager" name="manager_username" maxlength="80" autocomplete="off"></div>
<div class="col-md-6"><label class="form-label" for="{{ $prefix }}-password">Palavra-passe de quem autoriza</label><input class="form-control" type="password" id="{{ $prefix }}-password" name="manager_password" autocomplete="off"></div>
<div class="col-12"><label class="form-label" for="{{ $prefix }}-reason">{{ $reasonLabel ?? 'Motivo' }}</label><input class="form-control" id="{{ $prefix }}-reason" name="reason" maxlength="500"></div>
</div></details>
