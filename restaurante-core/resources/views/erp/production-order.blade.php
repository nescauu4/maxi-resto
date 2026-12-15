@extends('erp.layout')
@section('heading','Ordem de produção '.$order->reference())
@section('description',$order->product->name.' · '.\App\Support\Money::quantityDisplay($order->planned_quantity).' '.$order->product->base_unit.' em '.$order->location->name.' · receita versão '.$order->recipe->number)
@section('actions')<a class="btn btn-outline-dark" href="{{ route('erp.production') }}">Todas as ordens</a>@endsection
@section('erp-content')
@php($unit = $order->product->base_unit)
@php($open = in_array($order->state, ['planned','in_progress'], true))
<p><span class="status-pill {{ $order->state==='completed'?'status-active':'' }}">{{ \App\Models\ProductionOrder::STATES[$order->state] }}</span> @if($order->close_reason)<span class="small text-secondary">· Encerrada: {{ $order->close_reason }}</span>@endif @if($order->notes)<span class="small text-secondary">· {{ $order->notes }}</span>@endif</p>
<section class="workspace-card mb-3"><h2 class="h5">Receita usada (versão {{ $order->recipe->number }}, rende {{ \App\Support\Money::quantityDisplay($order->recipe->yield_quantity) }} {{ $unit }})</h2>
<ul class="mb-0 small">@foreach($order->recipe->components as $c)<li>{{ $c->product->name }}: {{ \App\Support\Money::quantityDisplay((string) $c->gross()->toScale(6, \Brick\Math\RoundingMode::HalfUp)) }} {{ $c->product->base_unit }} bruto</li>@endforeach</ul></section>

<div class="table-responsive list-panel mb-3"><table class="table align-middle mb-0"><thead><tr><th>Parcela</th><th>Quantidade</th><th>Ingredientes consumidos</th><th>Custo</th><th>Resultado</th></tr></thead><tbody>
@forelse($order->batches as $b)<tr><td>{{ $b->sequence }}<br><small class="text-secondary">{{ $b->confirmed_at->timezone('Africa/Maputo')->format('d/m H:i') }}</small></td><td>{{ \App\Support\Money::quantityDisplay($b->quantity) }} {{ $unit }}</td>
<td class="small">@foreach($issues[$b->id] ?? [] as $i){{ $i->product->name }} {{ \App\Support\Money::quantityDisplay($i->quantity) }} {{ $i->product->base_unit }}<br>@endforeach</td>
<td>{{ \App\Support\Money::display($b->cost_cents) }}@if($b->provisional)<br><small class="text-warning-emphasis">Provisório (falta autorizada)</small>@endif</td>
<td>@if($b->state==='in_progress')<span class="status-pill">Em curso</span>@else Boa: {{ \App\Support\Money::quantityDisplay($b->good_quantity) }} {{ $unit }}@if($b->lot) · lote {{ $b->lot->label() }}@endif @if(\Brick\Math\BigDecimal::of($b->loss_quantity)->isPositive())<br><small class="text-danger">Perda: {{ \App\Support\Money::quantityDisplay($b->loss_quantity) }} {{ $unit }} — {{ $b->loss_reason }}</small>@endif @endif</td></tr>
@empty<tr><td colspan="5" class="text-center text-secondary py-4">Ainda nenhuma parcela confirmada. Planear não consumiu nada.</td></tr>@endforelse
</tbody></table></div>

@if($open)
<div class="row g-3">
@if($order->unconfirmed()->isPositive())
<div class="col-lg-6"><section class="workspace-card h-100"><h2 class="h5">Confirmar parcela</h2><p class="small text-secondary">Os ingredientes saem do stock de {{ $order->location->name }} agora (lotes com validade mais próxima primeiro). Falta produzir {{ \App\Support\Money::quantityDisplay((string) $order->unconfirmed()) }} {{ $unit }}.</p>
<form method="post" action="{{ route('erp.command','production-confirm') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}">
<label class="form-label" for="b-qty">Quantidade da parcela ({{ $unit }})</label><input class="form-control" id="b-qty" name="quantity" inputmode="decimal" required value="{{ old('quantity', \App\Support\Money::quantityInput((string) $order->unconfirmed())) }}">
@include('erp.optional-approval',['prefix'=>'shortage','summary'=>'Autorizar falta de stock (só se faltar ingrediente)','help'=>'Sem stock suficiente a parcela é recusada. Com a autorização do gerente, a diferença fica como falta com custo provisório, para regularizar depois.','reasonLabel'=>'Motivo da falta'])
<button class="btn btn-dark mt-3">Confirmar produção</button></form></section></div>
@endif
@foreach($order->batches->where('state','in_progress') as $b)
<div class="col-lg-6"><section class="workspace-card h-100"><h2 class="h5">Concluir parcela {{ $b->sequence }}</h2><p class="small text-secondary">Boa + perda = {{ \App\Support\Money::quantityDisplay($b->quantity) }} {{ $unit }}. A quantidade boa entra num lote de produção ao custo consumido por unidade boa.</p>
<form method="post" action="{{ route('erp.command','production-complete') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}"><input type="hidden" name="batch_id" value="{{ $b->id }}">
<div class="row g-3"><div class="col-md-4"><label class="form-label" for="g-{{ $b->id }}">Quantidade boa</label><input class="form-control" id="g-{{ $b->id }}" name="good_quantity" inputmode="decimal" required value="{{ \App\Support\Money::quantityInput($b->quantity) }}"></div>
<div class="col-md-4"><label class="form-label" for="l-{{ $b->id }}">Lote {{ $order->product->lot_tracked ? '' : '(opcional)' }}</label><input class="form-control" id="l-{{ $b->id }}" name="lot_code" maxlength="60" @required($order->product->lot_tracked)></div>
<div class="col-md-4"><label class="form-label" for="x-{{ $b->id }}">Validade {{ $order->product->expiry_required ? '' : '(opcional)' }}</label><input class="form-control" type="date" id="x-{{ $b->id }}" name="expires_at" @required($order->product->expiry_required)></div></div>
@include('erp.optional-approval',['prefix'=>'loss-'.$b->id,'summary'=>'Autorizar perda (se a quantidade boa for menor)','help'=>'Uma perda de produção exige o motivo e a autorização do gerente. Os ingredientes já consumidos não voltam ao stock.','reasonLabel'=>'Motivo da perda'])
<button class="btn btn-dark mt-3">Concluir parcela</button></form></section></div>
@endforeach
<div class="col-12"><section class="workspace-card"><h2 class="h5">Encerrar ordem</h2><p class="small text-secondary">Para parar antes de produzir tudo o que foi planeado. Parcelas em curso ficam como perda explícita (com autorização do gerente); nada volta ao stock.</p>
<form method="post" action="{{ route('erp.command','production-close') }}">@include('pos.key',['version'=>$order->version])<input type="hidden" name="order_id" value="{{ $order->id }}">
@if($order->batches->where('state','in_progress')->isNotEmpty())
@include('erp.approval',['prefix'=>'close','reasonLabel'=>'Motivo do encerramento'])
@else
<label class="form-label" for="close-reason">Motivo do encerramento</label><input class="form-control" id="close-reason" name="reason" minlength="5" maxlength="500" required>
@endif
<button class="btn btn-outline-danger mt-3">Encerrar ordem</button></form></section></div>
</div>
@endif
@endsection
