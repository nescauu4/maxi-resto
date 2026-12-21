{{-- Cash transfers between registers (POS-05): send with approval; the destination accepts or refuses. --}}
<section class="card" data-cash-transfers><header class="card-head"><h2>Transferência entre caixas</h2></header><div class="card-body stack-sm">
@foreach($transfers as $transfer)
@php($incoming = $transfer->target_session_id === $session->id)
<div class="kitchen-order small" data-transfer="{{ $transfer->id }}"><strong>#{{ $transfer->id }} · {{ \App\Support\Money::display($transfer->amount_cents) }}</strong>
{{ $incoming ? 'de '.$transfer->source->device->code.' ('.$transfer->source->operator->name.')' : 'para '.$transfer->target->device->code.' ('.$transfer->target->operator->name.')' }}
· {{ \App\Models\CashTransfer::STATES[$transfer->state] }}<span class="d-block muted">{{ $transfer->reason }}</span>
@if($incoming && $transfer->state === 'pending')
<div class="d-flex gap-2 mt-2">@foreach(['accept' => ['Contei e aceito', 'btn-primary'], 'reject' => ['Recusar e devolver', 'btn-danger']] as $decision => [$text, $class])
<form method="post" action="{{ route('pos.command', 'cash-transfer-resolve') }}">@include('pos.key', ['version' => $transfer->version])<input type="hidden" name="transfer_id" value="{{ $transfer->id }}"><input type="hidden" name="decision" value="{{ $decision }}"><button class="btn btn-sm {{ $class }}">{{ $text }}</button></form>
@endforeach</div>
@endif
</div>
@endforeach
@if($otherSessions->isEmpty())<p class="small muted mb-0">Não há outro caixa aberto para receber dinheiro.</p>
@else
<details class="mt-2"><summary>Enviar dinheiro para outro caixa</summary>
<form method="post" action="{{ route('pos.command', 'cash-transfer') }}" class="mt-2">@include('pos.key', ['version' => $session->version, 'sessionId' => $session->id])
<label class="form-label small" for="transfer-target">Caixa de destino</label><select class="form-select mb-2" id="transfer-target" name="target_session_id">@foreach($otherSessions as $other)<option value="{{ $other->id }}">{{ $other->device->code }} · {{ $other->operator->name }}</option>@endforeach</select>
<label class="form-label small" for="transfer-amount">Montante em MZN</label><input class="form-control" id="transfer-amount" name="amount" inputmode="decimal" required>
@include('pos.approval', ['prefix' => 'transfer', 'reasonLabel' => 'Motivo da transferência'])
<p class="small muted mt-2">O dinheiro sai já deste caixa. Entra no destino quando o operador o contar e aceitar; se recusar, volta a este caixa. Nenhum dos caixas pode iniciar a contagem com a transferência por aceitar.</p>
<button class="btn btn-primary">Autorizar transferência</button></form>
</details>
@endif
</div></section>
