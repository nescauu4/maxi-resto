@extends('erp.layout')
@section('heading','Stock por lote')
@section('description','Saldo físico por produto, local e lote. Lotes vencidos não entram no stock utilizável.')
@php($q = fn ($v) => \App\Support\Money::quantityDisplay($v))
@section('actions')
@can('stock.transfer')<button type="button" class="btn basic" data-open="transferir">@include('ui.icon', ['name' => 'ArrowLeftRight'])Transferir</button>@endcan
@can('stock.count')<button type="button" class="btn basic" data-open="ajuste">@include('ui.icon', ['name' => 'Trash2'])Desperdício ou ajuste</button>@endcan
@can('stock.receive')<button type="button" class="btn mainBtn" data-open="entrada">@include('ui.icon', ['name' => 'Plus'])Entrada sem compra</button>@endcan
@endsection
@section('erp-content')
@php($stockStarted = \App\Models\Establishment::whereKey(auth()->user()->establishment_id)->value('stock_started_at'))
@if(! $stockStarted)
<section class="panel pad mb-4"><h2 class="h5">Ativar o stock automático</h2>
<p class="small text-secondary mb-2">Depois do inventário de abertura (entradas de abertura, receções ou uma contagem aprovada), o gerente define o corte. A partir daí a cozinha, o balcão e as entregas tiram stock automaticamente. Nada do que aconteceu antes é descontado.</p>
@can('stock.adjust.approve')<form method="post" action="{{ route('erp.command','stock-activate') }}">@include('pos.key')<div class="row g-3 align-items-end">@include('erp.password',['prefix'=>'activate'])<div class="col-md-6"><button class="btn mainBtn">Ativar a partir de agora</button></div></div></form>
@else<p class="small mb-0">Peça ao gerente para ativar.</p>@endcan</section>
@endif
<div class="row g-3 mb-4">
<div class="col-md-4"><div class="metric-card"><span>Valor de stock com custo conhecido</span><strong>{{ \App\Support\Money::display($totals['value_cents']) }}</strong><small>Quantidade × custo de compra de cada lote (PR-08){{ $filters ? ' · filtro aplicado' : '' }}</small></div></div>
<div class="col-md-4"><div class="metric-card"><span>Linhas com custo provisório ou falta</span><strong>{{ $totals['provisional_rows'] }}</strong><small>Não incluídas no valor; regularizar quando a origem for conhecida</small></div></div>
<div class="col-md-4"><a class="metric-card" href="{{ route('erp.stock',['alert'=>'expired']) }}"><span>Lotes vencidos</span><strong>{{ $totals['expired_rows'] }}</strong><small>Bloqueados; retirar por desperdício aprovado</small></a></div>
</div>
<form method="get" class="panel filters row g-2 mb-3">
<div class="col-md-4"><label class="form-label small" for="f-product">Produto</label><select class="form-select" id="f-product" name="product_id"><option value="">Todos</option>@foreach($products as $p)<option value="{{ $p->id }}" @selected(($filters['product_id'] ?? null)==$p->id)>{{ $p->name }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label small" for="f-location">Local</label><select class="form-select" id="f-location" name="location_id"><option value="">Todos</option>@foreach($locations as $l)<option value="{{ $l->id }}" @selected(($filters['location_id'] ?? null)==$l->id)>{{ $l->name }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label small" for="f-alert">Validade</label><select class="form-select" id="f-alert" name="alert"><option value="">Todas</option><option value="expiring" @selected(($filters['alert'] ?? null)==='expiring')>A vencer em {{ \App\Http\Controllers\Erp\StockController::EXPIRY_WARNING_DAYS }} dias</option><option value="expired" @selected(($filters['alert'] ?? null)==='expired')>Vencidos</option></select></div>
<div class="col-md-2 d-flex align-items-end"><button class="btn basic">Filtrar</button></div></form>
<div class="panel tableBox mb-4"><div class="panelTop"><h2>Saldos por lote</h2></div><table class="table gridTable"><thead><tr><th>Produto</th><th>Local</th><th>Lote / origem</th><th>Estado</th><th class="text-end">Quantidade</th><th class="text-end">Custo unit.</th><th class="text-end">Valor</th></tr></thead><tbody>
@forelse($balances as $b)<tr>
<td><span class="small text-secondary">{{ $b->product->code }}</span><br>{{ $b->product->name }}</td><td>{{ $b->location->name }}</td>
<td>@if($b->lot){{ $b->lot->label() }}<br><span class="small text-secondary">{{ \App\Models\StockLot::ORIGINS[$b->lot->origin] }}{{ $b->lot->supplier ? ' · '.$b->lot->supplier->name : '' }}</span>@else<span class="text-danger">Sem lote (saldo de exceção)</span>@endif</td>
<td>@include('erp.lot-status',['lot'=>$b->lot])</td>
<td class="text-end {{ $b->lot ? '' : 'text-danger' }}">{{ $q($b->quantity) }} {{ $b->product->base_unit }}</td>
<td class="text-end">{{ $b->lot?->unit_cost !== null ? \App\Support\Money::unitDisplay($b->lot->unit_cost) : 'Provisório' }}</td>
<td class="text-end">{{ $b->lot?->unit_cost !== null && $b->lot ? \App\Support\Money::display(\App\Support\Money::line($b->quantity, $b->lot->unit_cost)) : '—' }}</td></tr>
@empty<tr><td colspan="7" class="text-center text-secondary py-5">Sem stock neste filtro. O stock entra pela receção de compras ou por uma entrada aprovada (inventário de abertura).</td></tr>@endforelse
</tbody></table></div>{{ $balances->links() }}

@if($shortages->isNotEmpty())
<section class="panel pad mb-4"><h2 class="h5">Faltas por regularizar</h2><p class="small text-secondary">Consumos autorizados sem stock suficiente. O custo fica provisório até regularizar; o histórico da falta mantém-se.</p>
@foreach($shortages as $case)
<details class="border-top py-3"><summary>{{ $case->product->name }} · {{ $case->location->name }} · faltam {{ $q($case->quantity) }} {{ $case->product->base_unit }} · {{ $case->source }}</summary>
@can('stock.receive')<form method="post" action="{{ route('erp.command','shortage-resolve') }}" class="mt-3">@include('pos.key',['version'=>$case->version])<input type="hidden" name="id" value="{{ $case->id }}">
<div class="row g-3"><div class="col-md-6"><label class="form-label" for="sr-{{ $case->id }}">Como regularizar</label><select class="form-select" id="sr-{{ $case->id }}" name="resolution"><option value="lot">Com stock que entretanto entrou neste local (custo real)</option><option value="adjustment">Ajuste aprovado (erro de registo/contagem)</option></select></div>
<div class="col-md-6"><label class="form-label" for="srr-{{ $case->id }}">Causa</label><input class="form-control" id="srr-{{ $case->id }}" name="reason" minlength="5" maxlength="500" required></div></div>
<details class="fold"><summary>Autorização do gerente (só para ajuste)</summary>
<div class="row g-3 mt-1"><div class="col-md-6"><label class="form-label" for="srm-{{ $case->id }}">Utilizador que autoriza</label><input class="form-control" id="srm-{{ $case->id }}" name="manager_username" autocomplete="off"></div>
<div class="col-md-6"><label class="form-label" for="srp-{{ $case->id }}">Palavra-passe de quem autoriza</label><input class="form-control" type="password" id="srp-{{ $case->id }}" name="manager_password" autocomplete="off"></div></div></details>
<button class="btn mainBtn mt-3">Regularizar falta</button></form>@endcan
</details>@endforeach
</section>@endif

@can('stock.transfer')
<x-drawer id="transferir" title="Transferir entre locais"><p class="small text-secondary">Sai da origem e entra no destino de imediato, pelos lotes de validade mais próxima, com o mesmo custo.</p>
<form method="post" action="{{ route('erp.command','transfer') }}">@include('pos.key')
<div class="row g-3"><div class="col-12"><label class="form-label" for="t-product">Produto</label><select class="form-select" id="t-product" name="product_id" required><option value="">Selecione</option>@foreach($products as $p)<option value="{{ $p->id }}">{{ $p->name }} ({{ $p->base_unit }})</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label" for="t-from">De</label><select class="form-select" id="t-from" name="from_location_id" required>@foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label" for="t-to">Para</label><select class="form-select" id="t-to" name="to_location_id" required>@foreach($locations as $l)<option value="{{ $l->id }}" @selected($loop->index===1)>{{ $l->name }}</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label" for="t-qty">Quantidade</label><input class="form-control" id="t-qty" name="quantity" inputmode="decimal" required></div>
<div class="col-md-6"><label class="form-label" for="t-reason">Observação (opcional)</label><input class="form-control" id="t-reason" name="reason" maxlength="500"></div></div>
<button class="btn mainBtn mt-3">Transferir</button></form></x-drawer>
@endcan
@can('stock.count')
<x-drawer id="ajuste" title="Desperdício ou ajuste de um lote"><p class="small text-secondary">Exige motivo e autorização do gerente (ST-09). Lotes vencidos só saem por desperdício.</p>
<form method="post" action="{{ route('erp.command','adjust') }}">@include('pos.key')
<div class="row g-3"><div class="col-12"><label class="form-label" for="a-balance">Produto · local · lote</label><select class="form-select" id="a-balance" name="balance_id" required><option value="">Selecione</option>@foreach($adjustable as $b)<option value="{{ $b->id }}">{{ $b->product->name }} · {{ $b->location->name }} · {{ $b->lot->label() }} · {{ $q($b->quantity) }} {{ $b->product->base_unit }}{{ $b->lot->expired() ? ' · VENCIDO' : '' }}</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label" for="a-kind">Tipo</label><select class="form-select" id="a-kind" name="kind"><option value="waste">Desperdício (perda física)</option><option value="adjustment">Ajuste</option></select></div>
<div class="col-md-6"><label class="form-label" for="a-direction">Sentido</label><select class="form-select" id="a-direction" name="direction"><option value="out">Retirar</option><option value="in">Acrescentar (só ajuste)</option></select></div>
<div class="col-md-6"><label class="form-label" for="a-qty">Quantidade</label><input class="form-control" id="a-qty" name="quantity" inputmode="decimal" required></div></div>
@include('erp.approval',['prefix'=>'adjust','reasonLabel'=>'Motivo (o que aconteceu)'])
<button class="btn mainBtn mt-3">Registar com autorização</button></form></x-drawer>
@endcan
@can('stock.receive')
<x-drawer id="entrada" title="Entrada sem compra"><p class="small text-secondary">Inventário de abertura, antes de começar a usar o stock, ou mercadoria encontrada sem registo. Cria um lote próprio. Sem custo conhecido, a entrada fica com custo provisório.</p>
<form method="post" action="{{ route('erp.command','entry') }}">@include('pos.key')
<div class="row g-3"><div class="col-md-4"><label class="form-label" for="e-origin">Origem</label><select class="form-select" id="e-origin" name="origin"><option value="opening">Inventário de abertura</option><option value="found">Mercadoria encontrada</option></select></div>
<div class="col-md-4"><label class="form-label" for="e-product">Produto</label><select class="form-select" id="e-product" name="product_id" required><option value="">Selecione</option>@foreach($products as $p)<option value="{{ $p->id }}">{{ $p->name }} ({{ $p->base_unit }}{{ $p->lot_tracked ? ', lote' : '' }}{{ $p->expiry_required ? ', validade' : '' }})</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label" for="e-location">Local</label><select class="form-select" id="e-location" name="location_id" required>@foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label" for="e-qty">Quantidade</label><input class="form-control" id="e-qty" name="quantity" inputmode="decimal" required></div>
<div class="col-md-3"><label class="form-label" for="e-lot">Lote</label><input class="form-control" id="e-lot" name="lot_code" maxlength="60"></div>
<div class="col-md-3"><label class="form-label" for="e-exp">Validade</label><input class="form-control" type="date" id="e-exp" name="expires_at"></div>
<div class="col-md-3"><label class="form-label" for="e-cost">Custo unitário MZN (se conhecido)</label><input class="form-control" id="e-cost" name="unit_cost" inputmode="decimal"></div></div>
@include('erp.approval',['prefix'=>'entry','reasonLabel'=>'Motivo / documento de suporte'])
<button class="btn mainBtn mt-3">Registar entrada com autorização</button></form></x-drawer>
@endcan
@endsection
