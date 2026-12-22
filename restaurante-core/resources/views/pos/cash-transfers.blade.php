{{-- Cash transfers between registers (POS-05): send with approval; the destination accepts or refuses. --}}
<section class="panel" data-cash-transfers><div class="panelTop"><h2>Transferência entre caixas</h2></div><div class="pad">
@foreach($transfers as $transfer)
@php($incoming = $transfer->target_session_id === $session->id)
<article class="entry" data-transfer="{{ $transfer->id }}">
    <div class="keyline"><strong>#{{ $transfer->id }} · {{ \App\Support\Money::display($transfer->amount_cents) }}</strong><em class="flag {{ $transfer->state === 'pending' ? 'wait' : ($transfer->state === 'accepted' ? 'good' : 'grey') }}">{{ \App\Models\CashTransfer::STATES[$transfer->state] }}</em></div>
    <p>{{ $incoming ? 'de '.$transfer->source->device->code.' ('.$transfer->source->operator->name.')' : 'para '.$transfer->target->device->code.' ('.$transfer->target->operator->name.')' }} · {{ $transfer->reason }}</p>
    @if($incoming && $transfer->state === 'pending')
    <div class="inline">@foreach(['accept' => ['Contei e aceito', 'mainBtn'], 'reject' => ['Recusar e devolver', 'dangerBtn']] as $decision => [$text, $class])
    <form method="post" action="{{ route('pos.command', 'cash-transfer-resolve') }}">@include('pos.key', ['version' => $transfer->version])<input type="hidden" name="transfer_id" value="{{ $transfer->id }}"><input type="hidden" name="decision" value="{{ $decision }}"><button class="btn {{ $class }}">{{ $text }}</button></form>
    @endforeach</div>
    @endif
</article>
@endforeach
@if($otherSessions->isEmpty())<p class="none">Não há outro caixa aberto para receber dinheiro.</p>
@else
<details class="fold"><summary>@include('ui.icon', ['name' => 'ArrowLeftRight'])Enviar dinheiro para outro caixa</summary>
<form class="editForm" method="post" action="{{ route('pos.command', 'cash-transfer') }}">@include('pos.key', ['version' => $session->version, 'sessionId' => $session->id])
<label for="transfer-target">Caixa de destino<select class="form-select" id="transfer-target" name="target_session_id">@foreach($otherSessions as $other)<option value="{{ $other->id }}">{{ $other->device->code }} · {{ $other->operator->name }}</option>@endforeach</select></label>
<label for="transfer-amount">Montante em MZN<input class="form-control" id="transfer-amount" name="amount" inputmode="decimal" required></label>
@include('pos.approval', ['prefix' => 'transfer', 'reasonLabel' => 'Motivo da transferência'])
<p>O dinheiro sai já deste caixa. Entra no destino quando o operador o contar e aceitar; se recusar, volta a este caixa. Nenhum dos caixas pode iniciar a contagem com a transferência por aceitar.</p>
<button class="btn mainBtn">Autorizar transferência</button></form>
</details>
@endif
</div></section>
