@extends('erp.layout')
@section('heading','Reconciliação digital')
@section('description','Cada linha do extrato liga-se ao recebimento já registado no caixa pela conta e pela referência, nunca só pelo valor. A reconciliação não cria recebimentos nem confirma pagamentos.')
@section('erp-content')
@php($m = fn ($c) => \App\Support\Money::display((int) $c))
<section class="workspace-card mb-4"><h2 class="h5">Registar linha do extrato</h2>
@if($accounts->isEmpty())<p class="text-secondary mb-0">Não há contas recebedoras configuradas.</p>@else
<form method="post" action="{{ route('erp.command','reconciliation-record') }}">@include('pos.key')
<div class="row g-3"><div class="col-md-4"><label class="form-label" for="rc-account">Conta recebedora</label><select class="form-select" id="rc-account" name="account_id">@foreach($accounts as $a)<option value="{{ $a->id }}">{{ __('pos.'.$a->method) }} · {{ $a->name }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label" for="rc-date">Data no extrato</label><input class="form-control" type="date" id="rc-date" name="observed_on" value="{{ today('Africa/Maputo')->toDateString() }}" required></div>
<div class="col-md-3"><label class="form-label" for="rc-ref">Referência</label><input class="form-control" id="rc-ref" name="external_reference" maxlength="100" required></div>
<div class="col-md-2"><label class="form-label" for="rc-amount">Valor (MZN)</label><input class="form-control" id="rc-amount" name="amount" inputmode="decimal" required></div></div>
<button class="btn btn-dark mt-3">Registar e comparar</button></form>@endif</section>
<h2 class="h5">Linhas do extrato</h2>
<div class="table-responsive list-panel mb-2"><table class="table align-middle mb-0"><thead><tr><th>Data</th><th>Conta</th><th>Referência</th><th>Extrato</th><th>Registado no caixa</th><th>Resultado</th><th></th></tr></thead><tbody>
@forelse($lines as $l)<tr><td>{{ $l->observed_on->format('d/m/Y') }}</td><td>{{ $l->account->name }}</td><td>{{ $l->external_reference }}</td><td>{{ $m($l->amount_cents) }}</td>
<td>@if($l->match_type==='payment')<a href="{{ route('pos.sales.show', \App\Models\PaymentAttempt::whereKey($l->match_id)->value('sale_id')) }}">Pagamento #{{ $l->match_id }}</a>@elseif($l->match_type)Sinal B2B #{{ $l->match_id }}@else — @endif
@if($l->expected_cents !== null)<br><small>{{ $m($l->expected_cents) }}</small>@endif</td>
<td><span class="status-pill {{ in_array($l->status,['matched','resolved']) ? 'status-active' : '' }}">{{ \App\Models\ReconciliationLine::STATUSES[$l->status] }}</span>@if($l->resolution_note)<br><small>{{ $l->resolution_note }} · {{ $l->resolver?->name }}</small>@endif</td>
<td>@if(in_array($l->status,['divergent','unmatched']))<details><summary class="small">Resolver</summary><form method="post" action="{{ route('erp.command','reconciliation-resolve') }}" class="mt-2">@include('pos.key')<input type="hidden" name="line_id" value="{{ $l->id }}">
@include('erp.approval',['prefix'=>'rs-'.$l->id,'reasonLabel'=>'Como foi resolvido'])<button class="btn btn-outline-dark btn-sm mt-2">Registar resolução</button></form></details>@endif</td></tr>
@empty<tr><td colspan="7" class="text-center text-secondary py-4">Ainda não há linhas de extrato.</td></tr>@endforelse
</tbody></table></div>{{ $lines->links() }}
<h2 class="h5 mt-4">Registados no caixa sem evidência no extrato</h2>
@include('erp.finance-period',['action'=>route('erp.reconciliation')])
<div class="table-responsive list-panel"><table class="table align-middle mb-0"><thead><tr><th>Registo</th><th>Conta</th><th>Referência</th><th>Valor</th><th>Estado no caixa</th></tr></thead><tbody>
@foreach($unproved as $p)<tr><td><a href="{{ route('pos.sales.show',$p->sale_id) }}">Venda #{{ $p->sale_id }}</a> · {{ $p->created_at->timezone('Africa/Maputo')->format('d/m H:i') }}</td><td>{{ $p->account?->name }}</td><td>{{ $p->external_reference }}</td><td>{{ $m($p->amount_cents) }}</td><td>{{ __('pos.'.$p->state) }}</td></tr>@endforeach
@foreach($unprovedDeposits as $r)<tr><td>Sinal B2B · {{ $r->customer->name }} · {{ $r->created_at->timezone('Africa/Maputo')->format('d/m H:i') }}</td><td>—</td><td>{{ $r->external_reference }}</td><td>{{ $m($r->amount_cents) }}</td><td>{{ $r->state==='pending' ? 'Pendente' : 'Confirmado' }}</td></tr>@endforeach
@if($unproved->isEmpty() && $unprovedDeposits->isEmpty())<tr><td colspan="5" class="text-center text-secondary py-4">Todos os registos digitais do período têm linha de extrato.</td></tr>@endif
</tbody></table></div>
@endsection
