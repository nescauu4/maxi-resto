@extends('pos.layout')
@section('heading','Fecho da sessão #'.$session->id)
@section('pos-content')
<section class="workspace-card"><p>Terminal {{ $session->device->code }} · Operador {{ $session->operator->name }} · {{ $session->closed_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }}</p>
<div class="row g-3"><div class="col-sm-4">Contado<strong class="d-block">{{ \App\Support\Money::display($session->counted_cents) }}</strong></div><div class="col-sm-4">Esperado<strong class="d-block">{{ \App\Support\Money::display($session->expected_cents) }}</strong></div><div class="col-sm-4">Diferença<strong class="d-block">{{ \App\Support\Money::display($session->difference_cents) }}</strong></div></div>
<p class="mt-3">Digitais confirmados no momento do fecho: <strong>{{ \App\Support\Money::display((int)$session->closing_snapshot['digital_confirmed_cents']) }}</strong></p>
<h2 class="h6 mt-4">Pendências aceites no fecho</h2>@forelse($session->closing_snapshot['pending'] as $item)<p class="small">Pagamento #{{ $item['id'] }} · {{ __('pos.'.$item['method']) }} · {{ \App\Support\Money::display($item['amount_cents']) }} · {{ __('pos.'.$item['state']) }}</p>@empty<p class="small text-secondary">Nenhuma.</p>@endforelse
<p class="small text-secondary">Este resumo está congelado. Confirmações digitais posteriores ficam na venda e na auditoria, sem alterar este fecho.</p>
<p>Reembolsos digitais confirmados nesta sessão: <strong>{{ \App\Support\Money::display((int)($session->closing_snapshot['digital_refunded_cents'] ?? 0)) }}</strong></p>
@foreach($session->closing_snapshot['pending_refunds'] ?? [] as $refund)<p class="small">Reembolso #{{ $refund['id'] }} pendente no fecho · {{ \App\Support\Money::display($refund['amount_cents']) }}</p>@endforeach
@if($approval)<p class="small mb-0">Autorização #{{ $approval->id }} · Motivo: {{ $approval->reason }}</p>@endif
</section>
@endsection

