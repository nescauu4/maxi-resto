@extends('erp.layout')
@section('heading','Compra '.$purchase->reference().' · revisão '.$purchase->revision)
@section('description',$purchase->supplier->name.' → '.$purchase->location->name.($purchase->expected_at ? ' · previsão '.$purchase->expected_at->format('d/m/Y') : ''))
@section('actions')<span class="status-pill {{ $purchase->state==='received'?'status-active':'' }}">{{ \App\Models\PurchaseOrder::STATES[$purchase->state] }}</span>@endsection
@php($q = fn ($v) => \App\Support\Money::quantityDisplay($v))
@section('erp-content')
@if($purchase->state_reason)<p class="small">Último motivo: {{ $purchase->state_reason }}</p>@endif
@if($purchase->divergent())<div class="alert alert-warning">Divergência por resolver: a última conferência não corresponde às quantidades aprovadas e nada entrou no stock. Repita a conferência com a entrega completa ou reabra a compra para uma nova revisão (exige nova aprovação).</div>@endif
@if($purchase->state==='draft' && auth()->user()->can('purchases.manage'))
<form method="post" action="{{ route('erp.command','purchase-save') }}" class="workspace-card mb-4">@include('pos.key',['version'=>$purchase->version])<input type="hidden" name="id" value="{{ $purchase->id }}">
@include('erp.purchase-fields')<button class="btn btn-outline-dark">Guardar rascunho</button></form>
@else
<div class="table-responsive list-panel mb-4"><table class="table align-middle mb-0"><thead><tr><th>Produto</th><th class="text-end">Quantidade</th><th class="text-end">Custo unitário</th><th class="text-end">Total</th></tr></thead><tbody>
@foreach($purchase->lines as $line)<tr><td>{{ $line->product->name }}</td><td class="text-end">{{ $q($line->quantity) }} {{ $line->product->base_unit }}</td><td class="text-end">{{ \App\Support\Money::unitDisplay($line->unit_cost) }}</td><td class="text-end">{{ \App\Support\Money::display($line->total_cents) }}</td></tr>@endforeach
<tr><th colspan="3">Total</th><th class="text-end">{{ \App\Support\Money::display($purchase->total_cents) }}</th></tr></tbody></table></div>
@endif

<div class="row g-4">
@if($purchase->state==='draft')@can('purchases.manage')
<div class="col-lg-6"><form method="post" action="{{ route('erp.command','purchase-submit') }}" class="workspace-card h-100">@include('pos.key',['version'=>$purchase->version])<input type="hidden" name="id" value="{{ $purchase->id }}">
<h2 class="h5">Submeter para aprovação</h2><p class="small text-secondary">Total desta revisão: {{ \App\Support\Money::display($purchase->total_cents) }}. Depois de submeter, só o gerente aprova ou devolve.</p><button class="btn btn-dark">Submeter</button></form></div>
@endcan @endif

@if($purchase->state==='submitted')@can('purchases.approve')
<div class="col-lg-6"><form method="post" action="{{ route('erp.command','purchase-approve') }}" class="workspace-card h-100">@include('pos.key',['version'=>$purchase->version])<input type="hidden" name="id" value="{{ $purchase->id }}">
<h2 class="h5">Aprovar revisão {{ $purchase->revision }}</h2><p class="small text-secondary">Aprova exatamente as linhas acima ({{ \App\Support\Money::display($purchase->total_cents) }}). A receção terá de corresponder a estas quantidades.</p>
<div class="row g-3">@include('erp.password',['prefix'=>'approve'])</div><button class="btn btn-dark mt-3">Aprovar compra</button></form></div>
<div class="col-lg-6"><form method="post" action="{{ route('erp.command','purchase-return') }}" class="workspace-card h-100">@include('pos.key',['version'=>$purchase->version])<input type="hidden" name="id" value="{{ $purchase->id }}">
<h2 class="h5">Devolver para revisão</h2><div class="row g-3"><div class="col-md-6"><label class="form-label" for="return-reason">Motivo</label><input class="form-control" id="return-reason" name="reason" minlength="5" maxlength="500" required></div>@include('erp.password',['prefix'=>'return'])</div>
<button class="btn btn-outline-dark mt-3">Devolver</button></form></div>
@endcan @endif

@if($purchase->state==='approved')@can('stock.receive')
<div class="col-12"><form method="post" action="{{ route('erp.command','purchase-receive') }}" class="workspace-card">@include('pos.key',['version'=>$purchase->version])<input type="hidden" name="id" value="{{ $purchase->id }}">
<h2 class="h5">Conferir e receber a entrega</h2><p class="small text-secondary">Conte o que chegou e indique a quantidade de cada linha (0 se não chegou). Só uma entrega igual a todas as linhas aprovadas é confirmada; qualquer diferença fica registada como divergência, sem entrada de stock.</p>
<div class="row g-3 mb-3"><div class="col-md-6"><label class="form-label" for="doc">Documento do fornecedor (guia/fatura)</label><input class="form-control" id="doc" name="document_reference" maxlength="80" value="{{ old('document_reference') }}" required></div>
<div class="col-md-6"><label class="form-label" for="r-notes">Observações</label><input class="form-control" id="r-notes" name="notes" maxlength="500" value="{{ old('notes') }}"></div></div>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Produto</th><th class="text-end">Aprovado</th><th style="width:160px">Recebido</th><th style="width:170px">Lote</th><th style="width:170px">Validade</th></tr></thead><tbody>
@foreach($purchase->lines as $line)<tr><td>{{ $line->product->name }}</td><td class="text-end">{{ $q($line->quantity) }} {{ $line->product->base_unit }}</td>
<td><input class="form-control" name="lines[{{ $line->id }}][quantity]" inputmode="decimal" value="{{ old('lines.'.$line->id.'.quantity') }}" aria-label="Recebido de {{ $line->product->name }}" required></td>
<td><input class="form-control" name="lines[{{ $line->id }}][lot_code]" maxlength="60" value="{{ old('lines.'.$line->id.'.lot_code') }}" aria-label="Lote de {{ $line->product->name }}" @required($line->product->lot_tracked)></td>
<td><input class="form-control" type="date" name="lines[{{ $line->id }}][expires_at]" value="{{ old('lines.'.$line->id.'.expires_at') }}" aria-label="Validade de {{ $line->product->name }}" @required($line->product->expiry_required)></td></tr>@endforeach
</tbody></table></div><button class="btn btn-dark">Confirmar conferência</button></form></div>
@endcan
@can('purchases.manage')
<div class="col-lg-6"><form method="post" action="{{ route('erp.command','purchase-reopen') }}" class="workspace-card h-100">@include('pos.key',['version'=>$purchase->version])<input type="hidden" name="id" value="{{ $purchase->id }}">
<h2 class="h5">Reabrir para alterar</h2><p class="small text-secondary">Cria a revisão {{ $purchase->revision + 1 }} em rascunho. Exige nova aprovação antes de receber.</p>
<label class="form-label" for="reopen-reason">Motivo</label><input class="form-control" id="reopen-reason" name="reason" minlength="5" maxlength="500" required><button class="btn btn-outline-dark mt-3">Reabrir</button></form></div>
@endcan @endif

@if(in_array($purchase->state,['draft','submitted','approved'],true))@can('purchases.approve')
<div class="col-lg-6"><form method="post" action="{{ route('erp.command','purchase-cancel') }}" class="workspace-card h-100">@include('pos.key',['version'=>$purchase->version])<input type="hidden" name="id" value="{{ $purchase->id }}">
<h2 class="h5">Cancelar compra</h2><div class="row g-3"><div class="col-md-6"><label class="form-label" for="cancel-reason">Motivo</label><input class="form-control" id="cancel-reason" name="reason" minlength="5" maxlength="500" required></div>@include('erp.password',['prefix'=>'cancel'])</div>
<button class="btn btn-outline-danger mt-3">Cancelar compra</button></form></div>
@endcan @endif
</div>

@if($purchase->receipts->isNotEmpty())
<section class="mt-4"><h2 class="h5">Conferências</h2>
@foreach($purchase->receipts as $receipt)<div class="workspace-card mb-3"><p class="mb-2"><strong>{{ $receipt->state==='confirmed' ? 'Receção confirmada' : 'Divergência' }}</strong> · revisão {{ $receipt->revision }} · {{ $receipt->created_at->format('d/m/Y H:i') }} · {{ $receipt->receiver->name }} · documento {{ $receipt->document_reference }}</p>
<ul class="small mb-0">@foreach($receipt->lines as $rl)@php($pl = $purchase->allLines->firstWhere('id',$rl->purchase_line_id))<li>{{ $pl->product->name }}: recebido {{ $q($rl->quantity) }} de {{ $q($pl->quantity) }} aprovado{{ $rl->lot_code ? ' · lote '.$rl->lot_code : '' }}{{ $rl->expires_at ? ' · val. '.$rl->expires_at->format('d/m/Y') : '' }}</li>@endforeach</ul></div>@endforeach
</section>@endif
@endsection
