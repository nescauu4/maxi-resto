@extends('erp.layout')
@section('heading','Contas a pagar')
@section('description','Despesas aprovadas pelo gerente e faturas de compras recebidas. Aprovar não paga; cada pagamento fica registado com o meio e a referência.')
@section('erp-content')
@php($m = fn ($c) => \App\Support\Money::display((int) $c))
<div class="d-flex gap-2 mb-2"><a class="btn btn-sm {{ $filter==='abertas'?'btn-dark':'btn-outline-dark' }}" href="{{ route('erp.payables') }}">Em aberto</a><a class="btn btn-sm {{ $filter==='todas'?'btn-dark':'btn-outline-dark' }}" href="{{ route('erp.payables',['estado'=>'todas']) }}">Todas</a></div>
<div class="table-responsive list-panel mb-2"><table class="table align-middle mb-0"><thead><tr><th>Ref.</th><th>Beneficiário</th><th>Descrição</th><th>Vencimento</th><th>Valor</th><th>Saldo</th><th>Estado</th><th></th></tr></thead><tbody>
@forelse($obligations as $o)<tr><td class="text-nowrap">{{ $o->reference() }}</td><td>{{ $o->beneficiary }}</td><td>{{ $o->description }}<br><small class="text-secondary">{{ \App\Models\FinanceObligation::CATEGORIES[$o->category] ?? $o->category }}</small></td>
<td class="text-nowrap {{ $o->overdue() ? 'text-danger fw-semibold' : '' }}">{{ $o->due_at?->format('d/m/Y') ?? '—' }}{{ $o->overdue() ? ' · Vencida' : '' }}</td><td class="text-nowrap">{{ $m($o->amount_cents) }}</td><td class="text-nowrap">{{ $m($o->balance()) }}</td>
<td><span class="status-pill {{ $o->state==='paid'?'status-active':'' }}">{{ \App\Models\FinanceObligation::STATES[$o->state] }}</span></td><td class="text-end"><a class="btn btn-outline-dark btn-sm" href="{{ route('erp.payables.show',$o->id) }}">Abrir</a></td></tr>
@empty<tr><td colspan="8" class="text-center text-secondary py-5">Sem contas {{ $filter==='abertas' ? 'em aberto' : '' }}.</td></tr>@endforelse
</tbody></table></div>{{ $obligations->links() }}
<div class="row g-3 mt-2">
@can('expenses.manage')<div class="col-lg-7"><section class="workspace-card h-100"><h2 class="h5">Nova despesa</h2><p class="small text-secondary">Fica por aprovar. O gerente aprova o valor, o beneficiário e o motivo.</p>
<form method="post" action="{{ route('erp.command','expense-save') }}">@include('pos.key')@include('erp.expense-fields',['expense'=>null])<button class="btn btn-dark mt-3">Registar despesa</button></form></section></div>
<div class="col-lg-5"><section class="workspace-card h-100"><h2 class="h5">Fatura de compra recebida</h2>
@if($purchases->isEmpty())<p class="text-secondary small mb-0">Não há compras recebidas sem conta a pagar.</p>@else
<p class="small text-secondary">O valor é o da compra aprovada e recebida. Uma fatura por compra.</p>
<form method="post" action="{{ route('erp.command','invoice-register') }}">@include('pos.key')
<label class="form-label" for="inv-purchase">Compra</label><select class="form-select mb-2" id="inv-purchase" name="purchase_id">@foreach($purchases as $p)<option value="{{ $p->id }}">{{ $p->reference() }} · {{ $p->supplier->name }} · {{ $m($p->total_cents) }}</option>@endforeach</select>
<label class="form-label" for="inv-doc">N.º do documento do fornecedor</label><input class="form-control mb-2" id="inv-doc" name="document_reference" maxlength="80" required>
<label class="form-label" for="inv-due">Vencimento</label><input class="form-control mb-2" type="date" id="inv-due" name="due_at">
<label class="form-label" for="inv-evidence">Comprovativo (onde está arquivado)</label><input class="form-control" id="inv-evidence" name="evidence" maxlength="300">
<button class="btn btn-dark mt-3">Registar conta a pagar</button></form>@endif</section></div>@endcan
</div>
@endsection
