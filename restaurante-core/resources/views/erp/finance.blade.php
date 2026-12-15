@extends('erp.layout')
@section('heading','Finanças · resumo')
@section('description','Financeiro operacional: vendas, recebimentos, adiantamentos, contas a receber e a pagar. Não é contabilidade nem declaração fiscal.')
@section('erp-content')
@php($m = fn ($c) => \App\Support\Money::display((int) $c))
@include('erp.finance-period',['action'=>route('erp.finance')])
<div class="row g-3 mb-4">
<div class="col-md-3"><div class="metric-card"><span>Vendas líquidas</span><strong>{{ $m($summary['net_sales_cents']) }}</strong><small>Vendas confirmadas {{ $m($summary['sales_cents']) }} − correções {{ $m($summary['adjustments_cents']) }}</small></div></div>
<div class="col-md-3"><div class="metric-card"><span>Recebido (líquido)</span><strong>{{ $m($summary['net_received_cents']) }}</strong><small>Pagamentos confirmados {{ $m($summary['received_cents']) }} − reembolsos {{ $m($summary['refunds_cents']) }}</small></div></div>
<div class="col-md-3"><div class="metric-card"><span>Saldo por receber das vendas do período</span><strong>{{ $m($summary['balance_due_cents']) }}</strong><small>Não desconta pagamentos pendentes</small></div></div>
<div class="col-md-3"><div class="metric-card"><span>Digitais pendentes</span><strong>{{ $m($summary['pending_cents']) }}</strong><small>Registados no período e ainda não confirmados; não são recebidos</small></div></div>
</div>
<div class="row g-3">
<div class="col-lg-6"><section class="workspace-card h-100"><h2 class="h5">Clientes</h2><dl class="row mb-0">
<dt class="col-8 fw-normal">Sinais recebidos no período</dt><dd class="col-4 text-end">{{ $m($summary['deposits_received_cents']) }}</dd>
<dt class="col-8 fw-normal">Sinais aplicados a vendas no período</dt><dd class="col-4 text-end">{{ $m($summary['deposits_applied_cents']) }}</dd>
<dt class="col-8 fw-normal">Sinais devolvidos no período</dt><dd class="col-4 text-end">{{ $m($summary['deposits_refunded_cents']) }}</dd>
<dt class="col-8">Crédito de clientes por usar (agora)</dt><dd class="col-4 text-end fw-semibold">{{ $m($summary['customer_credit_cents']) }}</dd>
<dt class="col-8">Vendas a crédito por receber (agora)</dt><dd class="col-4 text-end fw-semibold">{{ $m($summary['credit_receivable_cents']) }}</dd>
<dt class="col-8 fw-normal">… das quais vencidas</dt><dd class="col-4 text-end {{ $summary['credit_overdue_cents'] > 0 ? 'text-danger fw-semibold' : '' }}">{{ $m($summary['credit_overdue_cents']) }}</dd>
</dl><p class="small text-secondary mt-3 mb-0">Os sinais são crédito do cliente, não vendas: só contam como recebimento de venda quando aplicados numa entrega.</p></section></div>
<div class="col-lg-6"><section class="workspace-card h-100"><h2 class="h5">Contas a pagar</h2><dl class="row mb-0">
<dt class="col-8">Em aberto (agora)</dt><dd class="col-4 text-end fw-semibold">{{ $m($summary['payable_cents']) }}</dd>
<dt class="col-8 fw-normal">… das quais vencidas</dt><dd class="col-4 text-end {{ $summary['payable_overdue_cents'] > 0 ? 'text-danger fw-semibold' : '' }}">{{ $m($summary['payable_overdue_cents']) }}</dd>
<dt class="col-8 fw-normal">Despesas por aprovar (agora)</dt><dd class="col-4 text-end">{{ $m($summary['requested_cents']) }}</dd>
<dt class="col-8 fw-normal">Pago no período em dinheiro (caixa)</dt><dd class="col-4 text-end">{{ $m($summary['paid_out_cash_cents']) }}</dd>
<dt class="col-8 fw-normal">Pago no período por outros meios</dt><dd class="col-4 text-end">{{ $m($summary['paid_out_other_cents']) }}</dd>
</dl><a class="btn btn-outline-dark btn-sm mt-3" href="{{ route('erp.payables') }}">Ver contas a pagar</a></section></div>
</div>
<details class="mt-4 small text-secondary"><summary>Como se calcula</summary><ul class="mt-2">
<li>Período: do início do dia «De» ao fim do dia «Até», hora de Maputo. «Agora» é a posição no momento da consulta.</li>
<li>Vendas: vendas internas confirmadas no período; correções: devoluções/cancelamentos registados no período.</li>
<li>Recebido: pagamentos confirmados no período (dinheiro na hora; digitais quando o operador confirma), menos reembolsos de pagamentos confirmados.</li>
<li>Saldo por receber: total líquido das vendas do período menos o que já foi pago (inclui sinais aplicados).</li>
<li>Pagamentos de contas: pela data do pagamento; anulados não contam.</li></ul></details>
@endsection
