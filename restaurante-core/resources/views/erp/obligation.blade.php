@extends('erp.layout')
@section('heading',$obligation->reference().' · '.$obligation->beneficiary)
@section('description',(\App\Models\FinanceObligation::KINDS[$obligation->kind]).' · '.(\App\Models\FinanceObligation::CATEGORIES[$obligation->category] ?? $obligation->category).' · '.$obligation->description)
@section('actions')<a class="btn btn-outline-dark" href="{{ route('erp.payables') }}">Contas a pagar</a>@endsection
@section('erp-content')
@php($m = fn ($c) => \App\Support\Money::display((int) $c))
<p><span class="status-pill {{ $obligation->state==='paid'?'status-active':'' }}">{{ \App\Models\FinanceObligation::STATES[$obligation->state] }}</span>
@if($obligation->overdue())<span class="text-danger fw-semibold small"> · Vencida em {{ $obligation->due_at->format('d/m/Y') }}</span>@elseif($obligation->due_at)<span class="small text-secondary"> · vence em {{ $obligation->due_at->format('d/m/Y') }}</span>@endif</p>
<div class="row g-3 mb-3">
<div class="col-md-4"><div class="metric-card"><span>Valor</span><strong>{{ $m($obligation->amount_cents) }}</strong><small>Registado por {{ $obligation->creator->name }}</small></div></div>
<div class="col-md-4"><div class="metric-card"><span>Pago</span><strong>{{ $m($obligation->paid_cents) }}</strong><small>Soma dos pagamentos não anulados</small></div></div>
<div class="col-md-4"><div class="metric-card"><span>Saldo</span><strong>{{ $m($obligation->balance()) }}</strong><small>@if($obligation->decider){{ in_array($obligation->state,['rejected','cancelled']) ? 'Decidido' : 'Aprovado' }} por {{ $obligation->decider->name }}@if($obligation->decided_at) em {{ $obligation->decided_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }}@endif @else Aguarda aprovação do gerente @endif</small></div></div>
</div>
<p class="small">@if($obligation->purchase)Compra <a href="{{ route('erp.purchases.show',$obligation->purchase_order_id) }}">{{ $obligation->purchase->reference() }}</a> · @endif
@if($obligation->document_reference)Documento {{ $obligation->document_reference }} · @endif @if($obligation->evidence)Comprovativo: {{ $obligation->evidence }} · @endif
@if($obligation->decision_note)Nota: {{ $obligation->decision_note }}@endif</p>
<h2 class="h5">Pagamentos</h2>
<div class="table-responsive list-panel mb-3"><table class="table align-middle mb-0"><thead><tr><th>#</th><th>Data</th><th>Meio</th><th>Referência</th><th>Valor</th><th>Estado</th><th></th></tr></thead><tbody>
@forelse($obligation->payments as $p)<tr class="{{ $p->state==='voided' ? 'text-secondary' : '' }}"><td>{{ $p->id }}</td><td>{{ $p->paid_at->format('d/m/Y') }}</td><td>{{ \App\Models\FinanceObligation::PAYMENT_METHODS[$p->method] }}{{ $p->paid_from ? ' · '.$p->paid_from : '' }}</td>
<td>{{ $p->external_reference ?? ($p->cash_session_id ? 'Sessão de caixa #'.$p->cash_session_id : '—') }}<br><small>{{ $p->actor->name }}</small></td><td>{{ $m($p->amount_cents) }}</td><td>{{ $p->state==='voided' ? 'Anulado' : 'Pago' }}</td>
<td>@if($p->state==='confirmed' && $p->method!=='cash')@can('expenses.manage')<details><summary class="small">Anular</summary><form method="post" action="{{ route('erp.command','obligation-payment-void') }}" class="mt-2">@include('pos.key')<input type="hidden" name="payment_id" value="{{ $p->id }}">
@include('erp.approval',['prefix'=>'void-'.$p->id,'reasonLabel'=>'Motivo da anulação'])<button class="btn btn-outline-danger btn-sm mt-2">Anular pagamento</button></form></details>@endcan
@elseif($p->state==='confirmed')<small class="text-secondary">Anula-se no caixa</small>@endif</td></tr>
@empty<tr><td colspan="7" class="text-center text-secondary py-4">Sem pagamentos.</td></tr>@endforelse
</tbody></table></div>
<div class="row g-3">
@if($obligation->state==='requested')
@can('expenses.manage')@if($obligation->kind==='expense')<div class="col-lg-7"><section class="workspace-card h-100"><h2 class="h5">Corrigir antes da aprovação</h2>
<form method="post" action="{{ route('erp.command','expense-save') }}">@include('pos.key',['version'=>$obligation->version])<input type="hidden" name="id" value="{{ $obligation->id }}">@include('erp.expense-fields',['expense'=>$obligation])<button class="btn btn-dark mt-3">Guardar</button></form></section></div>@endif @endcan
@can('expenses.approve')<div class="col-lg-5"><section class="workspace-card h-100"><h2 class="h5">Decisão do gerente</h2><p class="small text-secondary">Aprovar {{ $m($obligation->amount_cents) }} a {{ $obligation->beneficiary }}. Aprovar não paga.</p>
<form method="post" action="{{ route('erp.command','expense-approve') }}" class="mb-3">@include('pos.key',['version'=>$obligation->version])<input type="hidden" name="id" value="{{ $obligation->id }}">
<label class="form-label small" for="ap-note">Nota (facultativa)</label><input class="form-control mb-2" id="ap-note" name="note" maxlength="500">
<div class="row">@include('erp.password',['prefix'=>'approve'])</div><button class="btn btn-dark mt-2">Aprovar despesa</button></form>
<details><summary class="small">Rejeitar</summary><form method="post" action="{{ route('erp.command','expense-reject') }}" class="mt-2">@include('pos.key',['version'=>$obligation->version])<input type="hidden" name="id" value="{{ $obligation->id }}">
<label class="form-label small" for="rj-note">Motivo</label><input class="form-control mb-2" id="rj-note" name="note" maxlength="500" required><div class="row">@include('erp.password',['prefix'=>'reject'])</div><button class="btn btn-outline-danger mt-2">Rejeitar despesa</button></form></details></section></div>@endcan
@endif
@if($obligation->payable())
@can('expenses.manage')<div class="col-lg-7"><section class="workspace-card h-100"><h2 class="h5">Registar pagamento (sem dinheiro físico)</h2>
<p class="small text-secondary">Transferência, carteira móvel, cartão ou cheque já executados. Pagamentos em dinheiro fazem-se no POS → «Saídas de caixa», com a sessão aberta.</p>
<form method="post" action="{{ route('erp.command','obligation-pay') }}">@include('pos.key',['version'=>$obligation->version])<input type="hidden" name="id" value="{{ $obligation->id }}">
<div class="row g-3"><div class="col-md-6"><label class="form-label" for="pay-method">Meio</label><select class="form-select" id="pay-method" name="method">@foreach(\App\Actions\Erp\Finance::NON_CASH as $k)<option value="{{ $k }}">{{ \App\Models\FinanceObligation::PAYMENT_METHODS[$k] }}</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label" for="pay-amount">Valor (MZN)</label><input class="form-control" id="pay-amount" name="amount" inputmode="decimal" value="{{ \App\Support\Money::input($obligation->balance()) }}" required></div>
<div class="col-md-6"><label class="form-label" for="pay-date">Data do pagamento</label><input class="form-control" type="date" id="pay-date" name="paid_at" value="{{ today('Africa/Maputo')->toDateString() }}" required></div>
<div class="col-md-6"><label class="form-label" for="pay-from">Conta de saída</label><input class="form-control" id="pay-from" name="paid_from" maxlength="80" placeholder="Ex.: Banco · conta corrente" required></div>
<div class="col-12"><label class="form-label" for="pay-ref">Referência da operação</label><input class="form-control" id="pay-ref" name="external_reference" maxlength="100" required><p class="small text-secondary mt-1 mb-0">Sem números completos de cartão nem credenciais.</p></div></div>
<button class="btn btn-dark mt-3">Registar pagamento</button></form></section></div>@endcan
@endif
@if(in_array($obligation->state,['requested','approved']) && $obligation->paid_cents === 0)
@can('expenses.approve')<div class="col-lg-5"><section class="workspace-card h-100"><h2 class="h5">Cancelar</h2><p class="small text-secondary">Só sem pagamentos (ex.: fatura duplicada). Fica no histórico.</p>
<form method="post" action="{{ route('erp.command','obligation-cancel') }}">@include('pos.key',['version'=>$obligation->version])<input type="hidden" name="id" value="{{ $obligation->id }}">
<label class="form-label small" for="cn-note">Motivo</label><input class="form-control mb-2" id="cn-note" name="note" maxlength="500" required><div class="row">@include('erp.password',['prefix'=>'cancel'])</div><button class="btn btn-outline-danger mt-2">Cancelar obrigação</button></form></section></div>@endcan
@endif
</div>
@endsection
