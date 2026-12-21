@extends('pos.layout')
@section('heading', $account->channel === 'table' ? 'Atendimento #'.$account->id.' · '.$account->label() : $account->label())
@section('pos-content')
@php($open = $account->state === 'open' && ! $account->fulfilment)
@php($isTable = $account->channel === 'table')
@php($pendingItems = $account->items->filter(fn ($item) => $item->remaining()->isPositive()))
@php($unsentItems = $account->items->filter(fn ($item) => $item->unsent()->isPositive()))
@php($kitchenOpen = $open && $account->awaitsKitchen())
<div class="row g-4">
<div class="col-lg-6">
<section class="workspace-card mb-4">
<div class="d-flex justify-content-between flex-wrap gap-2"><div>
<h2 class="h5 mb-1">{{ $isTable ? ($open ? 'Atendimento aberto' : 'Atendimento encerrado') : 'Pedido '.$account->reference().$account->id.' · '.\App\Models\ServiceAccount::STAGES[$account->stage()] }}</h2>
<p class="small text-secondary mb-0">Aberto em {{ $account->opened_at->timezone('Africa/Maputo')->format('d/m H:i') }}@if($account->guests) · {{ $account->guests }} {{ $account->guests === 1 ? 'pessoa' : 'pessoas' }}@endif
@if($account->closed_at) · Encerrado em {{ $account->closed_at->timezone('Africa/Maputo')->format('d/m H:i') }}@endif</p></div>
<div class="text-end"><span class="small text-secondary d-block">Por cobrar</span><strong class="fs-5" data-pending-total>{{ \App\Support\Money::display($pendingCents) }}</strong></div></div>
@if($isTable && $account->billPending())
<p class="alert alert-info mt-3 mb-0" data-bill-pending>Conta pedida pelo MVL às {{ $account->bill_requested_at->timezone('Africa/Maputo')->format('H:i') }}{{ $account->billRequester ? ' por '.$account->billRequester->name : '' }}. Confirme o consumo e cobre no caixa.</p>
@endif
@if($open && $isTable)
<div class="d-flex flex-wrap gap-2 mt-3">
@foreach($account->tables as $table)
<span class="border rounded px-2 py-1 d-inline-flex align-items-center gap-2"><strong>{{ $table->name }}</strong>
@if($account->tables->count() > 1)@can('orders.create')<form method="post" action="{{ route('pos.command', 'table-release') }}">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}"><input type="hidden" name="table_id" value="{{ $table->id }}"><button class="btn btn-link btn-sm p-0 text-secondary">Libertar</button></form>@endcan @endif
</span>
@endforeach
</div>
@can('orders.create')
@if($freeTables->isNotEmpty())
<form class="d-flex gap-2 mt-3" method="post" action="{{ route('pos.command', 'table-add') }}">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<label class="visually-hidden" for="join-table">Juntar mesa</label><select class="form-select form-select-sm" id="join-table" name="table_id">@foreach($freeTables as $table)<option value="{{ $table->id }}">{{ $table->name }}</option>@endforeach</select>
<button class="btn btn-outline-dark btn-sm text-nowrap">Juntar mesa</button></form>
@endif
<p class="small text-secondary mt-2 mb-0">Libertar uma mesa não apaga consumos, vendas ou pagamentos.</p>
@endcan
@endif
@unless($isTable)
@include('pos.channel-panel')
@endunless
</section>

<section class="workspace-card mb-4"><h2 class="h5">Consumo</h2>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Produto</th><th>Pedido</th><th>Por resolver</th><th class="text-end">Valor por cobrar</th></tr></thead><tbody>
@forelse($account->items as $item)
<tr data-item="{{ $item->id }}"><td>{{ $item->name }}@if($item->origin_item_id)<span class="d-block small text-secondary">Transferido de outro atendimento</span>@endif @if($item->note)<span class="d-block small text-secondary">{{ $item->note }}</span>@endif
@foreach($cancellations->get($item->id, collect()) as $cancel)<span class="d-block small text-danger">Cancelado {{ \App\Support\Money::quantityDisplay($cancel->quantity) }} {{ $item->unit }}{{ \Brick\Math\BigDecimal::of($cancel->sent_quantity)->isPositive() ? ' (já enviado à cozinha)' : '' }} · {{ $cancel->physical_state === 'used' ? 'Já usado' : 'Ainda não usado' }}{{ $cancel->destination ? ' · '.$cancel->destination : '' }}</span>@endforeach</td>
<td>{{ \App\Support\Money::quantityDisplay($item->quantity) }} {{ $item->unit }}
@if(\Brick\Math\BigDecimal::of($item->sold_quantity)->isPositive())<span class="d-block small text-secondary">Vendido {{ \App\Support\Money::quantityDisplay($item->sold_quantity) }}</span>@endif
@if(\Brick\Math\BigDecimal::of($item->transferred_quantity)->isPositive())<span class="d-block small text-secondary">Transferido {{ \App\Support\Money::quantityDisplay($item->transferred_quantity) }}</span>@endif
@if(\Brick\Math\BigDecimal::of($item->sent_quantity)->isPositive())<span class="d-block small text-secondary">Na cozinha {{ \App\Support\Money::quantityDisplay($item->sent_quantity) }}</span>@endif
@if($open && $item->unsent()->isPositive())<span class="d-block small text-warning-emphasis">Por enviar {{ \App\Support\Money::quantityDisplay((string) $item->unsent()) }}</span>@endif</td>
<td>{{ \App\Support\Money::quantityDisplay((string) $item->remaining()) }} {{ $item->unit }}</td>
<td class="text-end">{{ \App\Support\Money::display($item->remainingCents()) }}</td></tr>
@empty<tr><td colspan="4" class="text-secondary">Ainda sem consumo. Adicione produtos.</td></tr>@endforelse
</tbody></table></div>

@if($open && $pendingItems->isNotEmpty())
@can('sales.confirm')
@if($canSell)
<form method="post" action="{{ route('pos.command', 'table-sell') }}" class="border-top pt-3">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<h3 class="h6">Cobrar</h3><p class="small text-secondary">Por defeito cobra tudo o que está por resolver. Para dividir por itens, reduza as quantidades desta conta. Para dividir por pessoas, cobre e divida no pagamento.</p>
@foreach($pendingItems as $item)
<div class="row g-2 align-items-center mb-2"><label class="col-7 col-form-label small" for="sell-{{ $item->id }}">{{ $item->name }} <span class="text-secondary">(até {{ \App\Support\Money::quantityDisplay((string) $item->remaining()) }} {{ $item->unit }})</span></label>
<div class="col-5"><input class="form-control form-control-sm" id="sell-{{ $item->id }}" name="quantities[{{ $item->id }}]" inputmode="decimal" value="{{ \App\Support\Money::quantityInput((string) $item->remaining()) }}"></div></div>
@endforeach
@can('orders.create')
<label class="form-check mt-3"><input class="form-check-input" type="checkbox" data-discount-toggle> <span class="form-check-label">Aplicar desconto (exige autorização)</span></label>
<fieldset class="border rounded p-3 mt-2" data-discount-fields disabled hidden><legend class="visually-hidden">Desconto</legend>
<div class="row g-2"><div class="col-6"><label class="form-label small" for="discount-kind">Tipo</label><select class="form-select form-select-sm" id="discount-kind" name="discount_kind"><option value="amount">Valor (MZN)</option><option value="percent">Percentagem</option></select></div>
<div class="col-6"><label class="form-label small" for="discount-value">Desconto</label><input class="form-control form-control-sm" id="discount-value" name="discount_value" inputmode="decimal" required></div></div>
<p class="small text-secondary mt-2 mb-0">Aplica-se só às quantidades desta cobrança e é distribuído pelas linhas para devoluções futuras.</p>
@include('pos.approval', ['prefix' => 'discount', 'approvalLabel' => 'responsável com competência de preços', 'reasonLabel' => 'Motivo do desconto'])
</fieldset>
@endcan
<button class="btn btn-dark btn-lg w-100 mt-2">Confirmar venda dos itens selecionados</button></form>
@else
<p class="border-top pt-3 mb-0">Para cobrar, abra uma sessão de caixa neste terminal. <a href="{{ route('pos.cash') }}">Abrir caixa</a></p>
@endif
@endcan

@can('orders.create')
@if($isTable)
<details class="border-top pt-3 mt-3"><summary>Transferir itens para outro atendimento</summary>
@if($targets->isEmpty())<p class="small text-secondary mt-2">Não há outro atendimento aberto.</p>
@else
<form method="post" action="{{ route('pos.command', 'table-transfer') }}" class="mt-3">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<label class="form-label" for="transfer-target">Destino</label><select class="form-select mb-3" id="transfer-target" name="target_account_id">@foreach($targets as $target)<option value="{{ $target->id }}">#{{ $target->id }} · {{ $target->label() }}</option>@endforeach</select>
@foreach($pendingItems as $item)
<div class="row g-2 align-items-center mb-2"><label class="col-7 col-form-label small" for="transfer-{{ $item->id }}">{{ $item->name }} <span class="text-secondary">(até {{ \App\Support\Money::quantityDisplay((string) $item->remaining()) }})</span></label>
<div class="col-5"><input class="form-control form-control-sm" id="transfer-{{ $item->id }}" name="quantities[{{ $item->id }}]" inputmode="decimal" placeholder="0"></div></div>
@endforeach
@include('pos.approval', ['prefix' => 'transfer', 'approvalLabel' => 'responsável com competência de transferência', 'reasonLabel' => 'Motivo da transferência'])
<button class="btn btn-outline-dark mt-3">Autorizar transferência</button></form>
<form method="post" action="{{ route('pos.command', 'table-merge') }}" class="mt-4 border-top pt-3">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<h3 class="h6">Juntar este atendimento a outro</h3><p class="small text-secondary">Move as mesas e todos os itens por resolver. Vendas e pagamentos já feitos ficam neste atendimento, que tem de estar liquidado.</p>
<label class="form-label" for="merge-target">Destino</label><select class="form-select" id="merge-target" name="target_account_id">@foreach($targets as $target)<option value="{{ $target->id }}">#{{ $target->id }} · {{ $target->label() }}</option>@endforeach</select>
@include('pos.approval', ['prefix' => 'merge', 'approvalLabel' => 'responsável com competência de transferência', 'reasonLabel' => 'Motivo da junção'])
<button class="btn btn-outline-dark mt-3">Autorizar junção</button></form>
@endif
</details>
@endif

<details class="border-top pt-3 mt-3"><summary>Cancelar item não vendido</summary>
<form method="post" action="{{ route('pos.command', 'table-cancel-item') }}" class="mt-3">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<label class="form-label" for="cancel-item">Item</label><select class="form-select mb-3" id="cancel-item" name="item_id">@foreach($pendingItems as $item)<option value="{{ $item->id }}">{{ $item->name }} · por resolver {{ \App\Support\Money::quantityDisplay((string) $item->remaining()) }} {{ $item->unit }}</option>@endforeach</select>
<label class="form-label" for="cancel-quantity">Quantidade a cancelar</label><input class="form-control mb-3" id="cancel-quantity" name="quantity" inputmode="decimal" value="1" required>
<label class="form-label" for="cancel-physical">Uso físico</label><select class="form-select mb-3" id="cancel-physical" name="physical_state" required><option value="">Selecione</option><option value="not_used">Ainda não usado</option><option value="used">Já usado</option></select>
<label class="form-label" for="cancel-destination">Destino físico (obrigatório se já usado)</label><input class="form-control" id="cancel-destination" name="destination" maxlength="300">
@include('pos.approval', ['prefix' => 'cancel', 'reasonLabel' => 'Motivo do cancelamento'])
<button class="btn btn-outline-danger mt-3">Autorizar cancelamento</button></form>
</details>
@endcan
@endif
</section>

<section class="workspace-card mb-4" data-kitchen><h2 class="h5">Cozinha</h2>
@if($open && $unsentItems->isNotEmpty())
@can('orders.create')
<form method="post" action="{{ route('pos.command', 'table-send') }}" class="mb-3">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
<p class="small text-secondary">Por defeito envia tudo o que ainda não foi enviado. Ponha 0 nos itens que não vão à cozinha (por exemplo, bebidas servidas no balcão).</p>
@foreach($unsentItems as $item)
<div class="row g-2 align-items-center mb-2"><label class="col-7 col-form-label small" for="send-{{ $item->id }}">{{ $item->name }}@if($item->note) <span class="text-secondary">· {{ $item->note }}</span>@endif</label>
<div class="col-5"><input class="form-control form-control-sm" id="send-{{ $item->id }}" name="quantities[{{ $item->id }}]" inputmode="decimal" value="{{ \App\Support\Money::quantityInput((string) $item->unsent()) }}"></div></div>
@endforeach
<button class="btn btn-dark w-100 mt-2">Enviar para a cozinha</button></form>
@endcan
@endif
@forelse($tickets as $ticket)
<div class="border-top py-2" data-kitchen-ticket="{{ $ticket->number }}"><div class="d-flex justify-content-between gap-2 align-items-center">
<span><strong>Pedido {{ $ticket->number }}</strong> · {{ $ticket->sent_at->timezone('Africa/Maputo')->format('H:i') }}@if($ticket->label !== $account->label()) · <span class="text-secondary">{{ $ticket->label }}</span>@endif</span>
<span class="status-pill {{ in_array($ticket->state, ['ready', 'delivered']) ? 'status-active' : '' }}">{{ $ticket->stateLabel() }}</span></div>
<ul class="small mb-1 mt-1 ps-3">@foreach($ticket->lines as $line)
@if($line->attached()->isPositive())<li>{{ \App\Support\Money::quantityDisplay((string) $line->attached()) }} {{ $line->unit }} {{ $line->name }}@if($line->transfer_note) <span class="text-secondary">· {{ $line->transfer_note }}</span>@endif</li>@endif
@if(\Brick\Math\BigDecimal::of($line->cancelled_quantity)->isPositive())<li class="text-danger"><s>{{ \App\Support\Money::quantityDisplay($line->cancelled_quantity) }} {{ $line->unit }} {{ $line->name }}</s> cancelado</li>@endif
@endforeach</ul>
@if($ticket->state === 'ready')@can('orders.create')
<form method="post" action="{{ route('pos.command', 'kitchen-deliver') }}">@include('pos.key', ['version' => $ticket->version])<input type="hidden" name="ticket_id" value="{{ $ticket->id }}"><button class="btn btn-success btn-sm">Confirmar entrega à mesa</button></form>
@endcan @endif
</div>
@empty<p class="small text-secondary mb-0">Nada enviado à cozinha.</p>@endforelse
</section>

<section class="workspace-card"><h2 class="h5">Vendas {{ $isTable ? 'deste atendimento' : 'deste pedido' }}</h2>
@forelse($account->sales as $sale)
<a class="d-flex justify-content-between border-top py-2 text-decoration-none" href="{{ route('pos.sales.show', $sale) }}"><span>Venda #{{ $sale->id }} · {{ \App\Support\Money::display($sale->netTotal()) }}</span>
<span class="text-secondary">{{ $sale->credit() > 0 ? 'Crédito a devolver' : ($sale->balance() === 0 ? 'Liquidada' : 'Saldo '.\App\Support\Money::display($sale->balance())) }}</span></a>
@empty<p class="small text-secondary mb-0">Ainda não há vendas.</p>@endforelse
@if($open && $isTable)
@can('sales.confirm')
<form method="post" action="{{ route('pos.command', 'table-close') }}" class="mt-3">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
@include('pos.stock-shortage', ['prefix' => 'close-shortage'])
<button class="btn btn-outline-dark w-100 mt-2" @disabled($pendingItems->isNotEmpty() || $kitchenOpen)>Encerrar atendimento e libertar mesas</button></form>
<p class="small text-secondary mt-2 mb-0">Exige todos os itens resolvidos, vendas liquidadas, nenhum pagamento por confirmar e os pedidos de cozinha entregues ou cancelados.</p>
@endcan
@endif
</section>
</div>

<aside class="col-lg-6 pos-sticky">
@if($open)
@can('orders.create')
<section class="workspace-card pos-add"><h2 class="h5">Adicionar consumo</h2><p class="small text-secondary">Escolha a quantidade e, se precisar, a observação; depois toque no produto. O preço fica fixado agora e os itens só chegam à cozinha com «Enviar para a cozinha».</p>
@include('pos.categories')
@include('pos.product-bar', ['multiplier' => false])
<form method="post" action="{{ route('pos.command', 'table-item') }}">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">{{-- Enter in the fields must not add the first product. --}}<button type="submit" disabled hidden aria-hidden="true"></button>
<div class="row g-2 mb-3"><div class="col-4"><label class="form-label small" for="item-quantity">Quantidade</label><input class="form-control" inputmode="decimal" id="item-quantity" name="quantity" value="1" required></div>
<div class="col-8"><label class="form-label small" for="item-note">Observação</label><input class="form-control" id="item-note" name="note" maxlength="300" placeholder="Ex.: sem picante"></div></div>
<div class="pos-grid pos-grid-inline">@forelse($products as $product)@if($prices[$product->id])
<button class="pos-tile pos-tone-{{ $product->category_id % 8 }}" name="product_id" value="{{ $product->id }}" data-pos-product="{{ mb_strtolower($product->name.' '.$product->code) }}" data-category="{{ $product->category_id }}"><span class="pos-tile-mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}</span><span class="pos-tile-name">{{ $product->name }}</span><span class="pos-tile-price">{{ \App\Support\Money::display(\App\Support\Money::line('1', $prices[$product->id]->unit_price)) }}{{ $product->base_unit === 'un' ? '' : ' / '.$product->base_unit }}</span></button>
@endif
@empty<p class="text-secondary">Ative produtos e defina os preços no catálogo.</p>@endforelse</div></form>
</section>
@endcan
@else
@if($isTable)
<section class="workspace-card"><p class="mb-0">Atendimento encerrado. O histórico de consumo, vendas e pagamentos mantém-se para consulta.</p><a class="btn btn-dark mt-3" href="{{ route('pos.tables') }}">Voltar às mesas</a></section>
@else
<section class="workspace-card"><p class="mb-0">{{ $account->state === 'open' ? 'Pedido em entrega: já não aceita alterações.' : 'Pedido concluído. O histórico de itens, vendas e pagamentos mantém-se para consulta.' }}</p><a class="btn btn-dark mt-3" href="{{ route('pos.channels') }}">Voltar a takeaway e entregas</a></section>
@endif
@endif
</aside>
</div>
@endsection
