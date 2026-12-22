@extends('erp.layout')
@section('heading', 'Faturas emitidas')
@section('description', 'Faturas e notas de crédito do mês, com o IVA por taxa. Os documentos não se alteram nem se apagam.')
@section('actions')
<form method="post" action="{{ route('erp.invoices.export') }}">@csrf<input type="hidden" name="mes" value="{{ $month->format('Y-m') }}"><button class="btn mainBtn">@include('ui.icon', ['name' => 'FileText'])Ficheiro para o contabilista (CSV)</button></form>
@endsection
@section('erp-content')
@php($m = fn ($c) => \App\Support\Money::display((int) $c))
<form class="panel filters d-flex flex-wrap gap-2 align-items-end mb-3" method="get" action="{{ route('erp.invoices') }}"><div><label class="form-label small mb-1" for="month">Mês</label><input class="form-control form-control-sm" type="month" id="month" name="mes" value="{{ $month->format('Y-m') }}" required></div><button class="btn basic tiny">Ver mês</button></form>
@if($missing->isNotEmpty())<div class="notice wait mb-3" role="status">@include('ui.icon', ['name' => 'CircleAlert'])<div><strong>Vendas pagas sem fatura:</strong> {{ $missing->map(fn ($id) => '#'.$id)->implode(', ') }}{{ $missing->count() === 20 ? '…' : '' }}. Abra cada venda no caixa e emita a fatura.</div></div>@endif
<div class="row g-3 mb-3">
<div class="col-md-4"><div class="metric-card"><span>Total faturado</span><strong>{{ $m($summary['total_cents']) }}</strong><small>{{ $summary['invoices'] }} {{ $summary['invoices'] === 1 ? 'fatura' : 'faturas' }}, menos {{ $summary['credit_notes'] }} {{ $summary['credit_notes'] === 1 ? 'nota' : 'notas' }} de crédito</small></div></div>
<div class="col-md-4"><div class="metric-card"><span>Valor sem IVA</span><strong>{{ $m($summary['net_cents']) }}</strong></div></div>
<div class="col-md-4"><div class="metric-card"><span>IVA</span><strong>{{ $m($summary['tax_cents']) }}</strong></div></div></div>
@if(count($summary['rates']) > 1)<div class="panel tableBox mb-3"><div class="panelTop"><h2>IVA por taxa</h2></div><table class="table gridTable"><thead><tr><th>Taxa</th><th>Valor sem IVA</th><th>IVA</th><th>Total</th></tr></thead><tbody>@foreach($summary['rates'] as $name => $rate)<tr><td>{{ \App\Models\TaxRate::label($name, $rate['rate_bp']) }}</td><td>{{ $m($rate['net_cents']) }}</td><td>{{ $m($rate['tax_cents']) }}</td><td>{{ $m($rate['total_cents']) }}</td></tr>@endforeach</tbody></table></div>@endif
<div class="panel tableBox mb-2"><div class="panelTop"><h2>Documentos</h2></div><table class="table gridTable"><thead><tr><th>Documento</th><th>Data</th><th>Cliente</th><th>Valor sem IVA</th><th>IVA</th><th>Total</th><th></th></tr></thead><tbody>
@forelse($documents as $document)<tr><td class="text-nowrap"><a class="rowLink" href="{{ route('erp.invoices.show', $document) }}">{{ $document->reference }}</a>@if($document->credited)<br><small class="text-secondary">corrige {{ $document->credited->reference }}</small>@endif</td><td class="text-nowrap">{{ $document->issued_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }}</td><td>{{ $document->customer_name ?? 'Consumidor final' }}@if($document->customer_nuit)<br><small class="text-secondary">NUIT {{ $document->customer_nuit }}</small>@endif</td>
@php($sign = $document->kind === 'credit_note' ? -1 : 1)
<td class="text-nowrap">{{ $m($sign * $document->net_cents) }}</td><td class="text-nowrap">{{ $m($sign * $document->tax_cents) }}</td><td class="text-nowrap">{{ $m($sign * $document->total_cents) }}</td><td class="text-end"><a class="rowGo" href="{{ route('erp.invoices.show', $document) }}" aria-label="Abrir {{ $document->reference }}">@include('ui.icon', ['name' => 'ChevronRight'])</a></td></tr>
@empty<tr><td colspan="7" class="text-center text-secondary py-5">Sem faturas neste mês.</td></tr>@endforelse
</tbody></table></div>{{ $documents->links() }}
<p class="small text-secondary">O ficheiro CSV serve para o contabilista preparar a comunicação mensal à Autoridade Tributária. O formato que o portal da AT aceita tem de ser confirmado com ele: o sistema não envia nada à AT.</p>
@endsection
