{{-- Customer fields for takeaway ($channel = takeaway) or delivery ($channel = delivery); $account is set when editing. --}}
@php($p = $prefix ?? $channel)
<div class="row g-2">
<div class="col-sm-6"><label class="form-label small" for="{{ $p }}-name">Nome do cliente</label><input class="form-control" id="{{ $p }}-name" name="customer_name" maxlength="120" value="{{ $account->customer_name ?? '' }}" required></div>
<div class="col-sm-6"><label class="form-label small" for="{{ $p }}-contact">Contacto{{ $channel === 'takeaway' ? ' (opcional)' : '' }}</label><input class="form-control" id="{{ $p }}-contact" name="contact" maxlength="60" inputmode="tel" value="{{ $account->contact ?? '' }}" @required($channel === 'delivery')></div>
@if($channel === 'delivery')
<div class="col-12"><label class="form-label small" for="{{ $p }}-address">Endereço</label><input class="form-control" id="{{ $p }}-address" name="address" maxlength="300" value="{{ $account->address ?? '' }}" required></div>
<div class="col-sm-6"><label class="form-label small" for="{{ $p }}-zone">Zona e taxa</label><select class="form-select" id="{{ $p }}-zone" name="delivery_zone_id" required><option value="">Selecione</option>@foreach($zones as $zone)<option value="{{ $zone->id }}" @selected(($account->delivery_zone_id ?? null) === $zone->id)>{{ $zone->name }} · {{ \App\Support\Money::display($zone->fee_cents) }}{{ $zone->active ? '' : ' (inativa)' }}</option>@endforeach</select></div>
<div class="col-sm-6"><label class="form-label small" for="{{ $p }}-courier">Responsável pela entrega (opcional agora)</label><input class="form-control" id="{{ $p }}-courier" name="courier" maxlength="120" value="{{ $account->courier ?? '' }}"></div>
@endif
<div class="col-sm-6"><label class="form-label small" for="{{ $p }}-expected">Previsão (hoje)</label><input class="form-control" type="time" id="{{ $p }}-expected" name="expected_at" value="{{ isset($account) && $account->expected_at ? $account->expected_at->timezone('Africa/Maputo')->format('H:i') : '' }}"></div>
<div class="col-sm-6"><label class="form-label small" for="{{ $p }}-instructions">Instruções (opcional)</label><input class="form-control" id="{{ $p }}-instructions" name="instructions" maxlength="300" value="{{ $account->instructions ?? '' }}"></div>
</div>
