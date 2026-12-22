@extends('pos.layout')
@section('heading','Fecho da sessão #'.$session->id)
@section('subheading', 'Terminal '.$session->device->code.' · Operador '.$session->operator->name.' · '.$session->closed_at->timezone('Africa/Maputo')->format('d/m/Y H:i'))
@section('page-actions')<a class="btn basic" href="{{ route('pos.index') }}">@include('ui.icon', ['name' => 'ArrowLeft'])Voltar</a>@endsection
@section('pos-content')
<div class="payLayout">
<section class="panel"><div class="panelTop"><h2>Dinheiro</h2><span class="flag good">Fechado</span></div>
<div class="detailList"><div class="keyline"><span>Contado</span><strong>{{ \App\Support\Money::display($session->counted_cents) }}</strong></div><div class="keyline"><span>Esperado</span><strong>{{ \App\Support\Money::display($session->expected_cents) }}</strong></div>
<div class="keyline"><span>Digitais confirmados no momento do fecho</span><strong>{{ \App\Support\Money::display((int)$session->closing_snapshot['digital_confirmed_cents']) }}</strong></div>
<div class="keyline"><span>Reembolsos digitais confirmados nesta sessão</span><strong>{{ \App\Support\Money::display((int)($session->closing_snapshot['digital_refunded_cents'] ?? 0)) }}</strong></div>
@if(($session->closing_snapshot['deposits_digital_confirmed_cents'] ?? 0) > 0)<div class="keyline"><span>Sinais B2B digitais confirmados</span><strong>{{ \App\Support\Money::display((int) $session->closing_snapshot['deposits_digital_confirmed_cents']) }}</strong></div>@endif</div>
<div class="due"><div class="keyline"><span>Diferença</span><strong>{{ \App\Support\Money::display($session->difference_cents) }}</strong></div></div></section>
<section class="panel"><div class="panelTop"><h2>Pendências aceites no fecho</h2></div><div class="pad">
@forelse($session->closing_snapshot['pending'] as $item)<p>Pagamento #{{ $item['id'] }} · {{ __('pos.'.$item['method']) }} · {{ \App\Support\Money::display($item['amount_cents']) }} · {{ __('pos.'.$item['state']) }}</p>@empty<p class="none">Nenhum pagamento pendente.</p>@endforelse
@foreach($session->closing_snapshot['pending_deposits'] ?? [] as $deposit)<p>Sinal B2B #{{ $deposit['id'] }} (ENC-{{ $deposit['b2b_order_id'] }}) pendente no fecho · {{ __('pos.'.$deposit['method']) }} · {{ \App\Support\Money::display($deposit['amount_cents']) }}</p>@endforeach
@foreach($session->closing_snapshot['pending_refunds'] ?? [] as $refund)<p>Reembolso #{{ $refund['id'] }} pendente no fecho · {{ \App\Support\Money::display($refund['amount_cents']) }}</p>@endforeach
@if($approval)<p>Autorização #{{ $approval->id }} · Motivo: {{ $approval->reason }}</p>@endif
<p class="none">Este resumo está congelado. Confirmações digitais posteriores ficam na venda e na auditoria, sem alterar este fecho.</p></div></section>
</div>
@endsection
