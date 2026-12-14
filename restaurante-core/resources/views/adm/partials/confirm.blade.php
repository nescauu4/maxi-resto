<div class="confirmation-box mt-4">
    <h2 class="h6">Confirmar alteração</h2>
    <p class="small text-secondary">{{ $consequence ?? 'A alteração ficará registada na auditoria com o seu nome.' }}</p>
    <div class="row g-3">
        <div class="col-md-7"><label for="reason-{{ $formId }}" class="form-label">Motivo</label><input id="reason-{{ $formId }}" class="form-control" name="reason" value="{{ old('reason') }}" minlength="5" maxlength="500" required></div>
        <div class="col-md-5"><label for="password-{{ $formId }}" class="form-label">A sua palavra-passe</label><input id="password-{{ $formId }}" class="form-control" type="password" name="current_password" autocomplete="current-password" required></div>
    </div>
</div>

