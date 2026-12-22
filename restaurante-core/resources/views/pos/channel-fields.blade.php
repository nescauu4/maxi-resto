{{-- Customer fields for takeaway ($channel = takeaway) or delivery ($channel = delivery); $account is set when editing. --}}
@php($p = $prefix ?? $channel)
<div class="pair"><label for="{{ $p }}-name">Nome do cliente<input class="form-control" id="{{ $p }}-name" name="customer_name" maxlength="120" value="{{ $account->customer_name ?? '' }}" required></label>
<label for="{{ $p }}-contact">Contacto{{ $channel === 'takeaway' ? ' (opcional)' : '' }}<input class="form-control" id="{{ $p }}-contact" name="contact" maxlength="60" inputmode="tel" value="{{ $account->contact ?? '' }}" @required($channel === 'delivery')></label></div>
@if($channel === 'delivery')
<label for="{{ $p }}-address">Endereço<input class="form-control" id="{{ $p }}-address" name="address" maxlength="300" value="{{ $account->address ?? '' }}" required></label>
<label for="{{ $p }}-zone">Zona e taxa<select class="form-select" id="{{ $p }}-zone" name="delivery_zone_id" required><option value="">Selecione</option>@foreach($zones as $zone)<option value="{{ $zone->id }}" @selected(($account->delivery_zone_id ?? null) === $zone->id)>{{ $zone->name }} · {{ \App\Support\Money::display($zone->fee_cents) }}{{ $zone->active ? '' : ' (inativa)' }}</option>@endforeach</select></label>
<label for="{{ $p }}-courier">Responsável pela entrega (opcional agora)<input class="form-control" id="{{ $p }}-courier" name="courier" maxlength="120" value="{{ $account->courier ?? '' }}"></label>
@endif
<div class="pair"><label for="{{ $p }}-expected">Previsão (hoje)<input class="form-control" type="time" id="{{ $p }}-expected" name="expected_at" value="{{ isset($account) && $account->expected_at ? $account->expected_at->timezone('Africa/Maputo')->format('H:i') : '' }}"></label>
<label for="{{ $p }}-instructions">Instruções (opcional)<input class="form-control" id="{{ $p }}-instructions" name="instructions" maxlength="300" value="{{ $account->instructions ?? '' }}"></label></div>
