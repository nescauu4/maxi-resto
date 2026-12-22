@extends('pos.layout')
@php($open = $account->state === 'open' && ! $account->fulfilment)
@php($isTable = $account->channel === 'table')
@php($pendingItems = $account->items->filter(fn ($item) => $item->remaining()->isPositive()))
@php($unsentItems = $account->items->filter(fn ($item) => $item->unsent()->isPositive()))
@php($kitchenOpen = $open && $account->awaitsKitchen())
@php($title = $isTable ? $account->label() : 'Pedido '.$account->reference().$account->id)
@section('heading', $isTable ? 'Atendimento #'.$account->id.' · '.$account->label() : $account->label())
@section('pos-fill', true)
@section('pos-content')
<main class="sale" id="conteudo">
<section class="counterPane" aria-label="{{ $open ? 'Produtos' : 'Atendimento' }}">
    <div class="tillHead"><h1>{{ $open ? 'Adicionar consumo' : ($isTable ? 'Atendimento encerrado' : \App\Models\ServiceAccount::STAGES[$account->stage()]) }}</h1><span>{{ $title }} · #{{ $account->id }}@if($account->guests) · {{ $account->guests }} {{ $account->guests === 1 ? 'pessoa' : 'pessoas' }}@endif</span><a class="kdsLink" href="{{ $isTable ? route('pos.tables') : route('pos.channels') }}">@include('ui.icon', ['name' => 'ArrowLeft'])<span>{{ $isTable ? 'Mesas' : 'Takeaway e entregas' }}</span></a></div>
    @if($isTable && $account->billPending())
    <div class="notice wait" data-bill-pending>@include('ui.icon', ['name' => 'ReceiptText'])<div>Conta pedida pelo MVL às {{ $account->bill_requested_at->timezone('Africa/Maputo')->format('H:i') }}{{ $account->billRequester ? ' por '.$account->billRequester->name : '' }}. Confirme o consumo e cobre no caixa.</div></div>
    @endif
    @if($open && auth()->user()->can('orders.create'))
    @include('pos.category-tabs')
    <form class="tilesForm" method="post" action="{{ route('pos.command', 'table-item') }}">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">{{-- Enter in the fields must not add the first product. --}}<button type="submit" disabled hidden aria-hidden="true"></button>
        <div class="tillSearch"><label class="mult" for="item-quantity">Qtd<input inputmode="decimal" id="item-quantity" name="quantity" value="1" aria-label="Quantidade" required></label><label class="find" for="item-note">@include('ui.icon', ['name' => 'PencilLine'])<span class="visually-hidden">Observação</span><input id="item-note" name="note" maxlength="300" placeholder="Nota para a cozinha (ex.: sem picante)"></label></div>
        <div class="tiles">
            @forelse($products as $product)@if($prices[$product->id])
            <button class="tile hue{{ \App\Support\CategoryStyle::hue($product->category) }}" name="product_id" value="{{ $product->id }}" data-pos-product="{{ mb_strtolower($product->name.' '.$product->code) }}" data-category="{{ $product->category_id }}"><span class="tileTop">@include('ui.icon', ['name' => \App\Support\CategoryStyle::icon($product->category), 'size' => 26])</span><b>{{ $product->name }}</b><small>{{ \App\Support\Money::display(\App\Support\Money::line('1', $prices[$product->id]->unit_price)) }}{{ $product->base_unit === 'un' ? '' : ' / '.$product->base_unit }}</small></button>
            @endif
            @empty<section class="noContent">@include('ui.icon', ['name' => 'PackageOpen', 'size' => 44])<h3>Sem produtos à venda</h3><p>Ative produtos e defina os preços no catálogo.</p></section>@endforelse
            <section class="noContent" data-filter-empty hidden>@include('ui.icon', ['name' => 'PackageOpen', 'size' => 44])<h3>Sem produtos</h3><p>Tente outra pesquisa.</p></section>
        </div>
    </form>
    @elseif($open)
    <section class="noContent">@include('ui.icon', ['name' => 'ReceiptText', 'size' => 44])<h3>Atendimento aberto</h3><p>A sua conta não tem permissão para lançar produtos.</p></section>
    @else
    <section class="noContent">@include('ui.icon', ['name' => 'CircleCheck', 'size' => 44])<h3>{{ $isTable ? 'Atendimento encerrado' : \App\Models\ServiceAccount::STAGES[$account->stage()] }}</h3><p>{{ $isTable ? 'O histórico de consumo, vendas e pagamentos mantém-se para consulta.' : ($account->state === 'open' ? 'Pedido em entrega: já não aceita alterações.' : 'O histórico de itens, vendas e pagamentos mantém-se para consulta.') }}</p><a class="btn mainBtn" href="{{ $isTable ? route('pos.tables') : route('pos.channels') }}">{{ $isTable ? 'Voltar às mesas' : 'Voltar a takeaway e entregas' }}</a></section>
    @endif
</section>

<aside class="ticket" aria-label="{{ $title }}">
    <div class="ticketLabels"><span>Produto</span><span>Qtd</span><span>Por cobrar</span></div>
    <div class="ticketItems">
        @forelse($account->items as $item)
        <article class="ticketLine" data-item="{{ $item->id }}">
            <div class="ticketRow"><div><b>{{ $item->name }}</b>@if($item->note)<small>{{ $item->note }}</small>@endif @if($item->origin_item_id)<small>Transferido de outro atendimento</small>@endif</div><strong>{{ \App\Support\Money::quantityDisplay($item->quantity) }}{{ $item->unit === 'un' ? '' : ' '.$item->unit }}</strong><strong>{{ \App\Support\Money::display($item->remainingCents()) }}</strong></div>
            <p class="lineState">
                @if($open && $item->unsent()->isPositive())<span class="flag wait">Por enviar {{ \App\Support\Money::quantityDisplay((string) $item->unsent()) }}</span>@endif
                @php($served = $delivered->get($item->id, \Brick\Math\BigDecimal::zero()))
                @php($cooking = \Brick\Math\BigDecimal::of($item->sent_quantity)->minus($served))
                @if($cooking->isPositive())<span class="flag blue">Na cozinha {{ \App\Support\Money::quantityDisplay((string) $cooking) }}</span>@endif
                @if($served->isPositive())<span class="flag grey">Entregue {{ \App\Support\Money::quantityDisplay((string) $served) }}</span>@endif
                @if(\Brick\Math\BigDecimal::of($item->sold_quantity)->isPositive())<span class="flag good">Vendido {{ \App\Support\Money::quantityDisplay($item->sold_quantity) }}</span>@endif
                @if(\Brick\Math\BigDecimal::of($item->transferred_quantity)->isPositive())<span class="flag grey">Transferido {{ \App\Support\Money::quantityDisplay($item->transferred_quantity) }}</span>@endif
            </p>
            @foreach($cancellations->get($item->id, collect()) as $cancel)<p class="lineCancel">Cancelado {{ \App\Support\Money::quantityDisplay($cancel->quantity) }} {{ $item->unit }}{{ \Brick\Math\BigDecimal::of($cancel->sent_quantity)->isPositive() ? ' (já enviado à cozinha)' : '' }} · {{ $cancel->physical_state === 'used' ? 'Já usado' : 'Ainda não usado' }}{{ $cancel->destination ? ' · '.$cancel->destination : '' }}</p>@endforeach
        </article>
        @empty
        <section class="noContent">@include('ui.icon', ['name' => 'ShoppingBag', 'size' => 44])<h3>Ainda sem consumo</h3><p>Escolha um produto para começar.</p></section>
        @endforelse
        @if($tickets->isNotEmpty())
        <section class="ticketPart" data-kitchen><h2>Cozinha</h2>
            @foreach($tickets as $ticket)
            <article class="entry" data-kitchen-ticket="{{ $ticket->number }}">
                <div class="keyline"><strong>Pedido {{ $ticket->number }} · {{ $ticket->sent_at->timezone('Africa/Maputo')->format('H:i') }}@if($ticket->label !== $account->label()) · {{ $ticket->label }}@endif</strong><em class="flag {{ ['pending' => 'wait', 'preparing' => 'blue', 'ready' => 'good', 'delivered' => 'grey', 'cancelled' => 'bad'][$ticket->state] ?? 'grey' }}">{{ $ticket->stateLabel() }}</em></div>
                <ul>@foreach($ticket->lines as $line)
                @if($line->attached()->isPositive())<li>{{ \App\Support\Money::quantityDisplay((string) $line->attached()) }} {{ $line->unit }} {{ $line->name }}@if($line->transfer_note) <small>· {{ $line->transfer_note }}</small>@endif</li>@endif
                @if(\Brick\Math\BigDecimal::of($line->cancelled_quantity)->isPositive())<li class="lineCancel"><s>{{ \App\Support\Money::quantityDisplay($line->cancelled_quantity) }} {{ $line->unit }} {{ $line->name }}</s> cancelado</li>@endif
                @endforeach</ul>
                @if($ticket->state === 'ready')@can('orders.create')
                <form method="post" action="{{ route('pos.command', 'kitchen-deliver') }}">@include('pos.key', ['version' => $ticket->version])<input type="hidden" name="ticket_id" value="{{ $ticket->id }}"><button class="btn mainBtn w-100">@include('ui.icon', ['name' => 'Check'])Confirmar entrega à mesa</button></form>
                @endcan @endif
            </article>
            @endforeach
        </section>
        @endif
        @if($account->sales->isNotEmpty())
        <section class="ticketPart"><h2>Vendas {{ $isTable ? 'deste atendimento' : 'deste pedido' }}</h2>
            @foreach($account->sales as $sale)
            <a class="keyline" href="{{ route('pos.sales.show', $sale) }}"><strong>Venda #{{ $sale->id }} · {{ \App\Support\Money::display($sale->netTotal()) }}</strong><em class="flag {{ $sale->credit() > 0 ? 'blue' : ($sale->balance() === 0 ? 'good' : 'wait') }}">{{ $sale->credit() > 0 ? 'Crédito a devolver' : ($sale->balance() === 0 ? 'Liquidada' : 'Saldo '.\App\Support\Money::display($sale->balance())) }}</em></a>
            @endforeach
        </section>
        @endif
        @unless($isTable)<section class="ticketPart"><h2>Cliente</h2>@include('pos.channel-panel')</section>@endunless
    </div>
    <div class="ticketSummary">
        @if($open && $unsentItems->isNotEmpty())@can('orders.create')<button type="button" class="btn basic" data-open="enviar">@include('ui.icon', ['name' => 'Send'])Enviar para a cozinha</button>@endcan @endif
        <div class="sumTitle"><div><b>Por cobrar</b><small>{{ $account->items->count() }} {{ $account->items->count() === 1 ? 'produto' : 'produtos' }}</small></div><strong data-pending-total>{{ \App\Support\Money::display($pendingCents) }}</strong></div>
        <div class="ticketEnd"><button type="button" class="btn basic" data-open="atendimento">@include('ui.icon', ['name' => 'Ellipsis'])Opções</button>
        @if($open && $isTable && $pendingItems->isEmpty() && $account->sales->isNotEmpty())<button type="button" class="btn payNow" data-open="encerrar">@include('ui.icon', ['name' => 'Check'])Encerrar</button>
        @else<button type="button" class="btn payNow" data-open="cobrar" @disabled(! $open || $pendingItems->isEmpty() || ! auth()->user()->can('sales.confirm'))>@include('ui.icon', ['name' => 'Banknote'])Registar</button>@endif</div>
    </div>
</aside>
</main>

@if($open && $unsentItems->isNotEmpty())
@can('orders.create')
<x-drawer id="enviar" title="Enviar para a cozinha">
    <form class="editForm" method="post" action="{{ route('pos.command', 'table-send') }}">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
        <p>Por defeito envia tudo o que ainda não foi enviado. Ponha 0 nos itens que não vão à cozinha (por exemplo, bebidas servidas no balcão).</p>
        @foreach($unsentItems as $item)
        <label class="amountRow" for="send-{{ $item->id }}"><span>{{ $item->name }}@if($item->note)<small>{{ $item->note }}</small>@endif</span><input class="form-control" id="send-{{ $item->id }}" name="quantities[{{ $item->id }}]" inputmode="decimal" value="{{ \App\Support\Money::quantityInput((string) $item->unsent()) }}"></label>
        @endforeach
        <button class="btn mainBtn">Enviar para a cozinha</button>
    </form>
</x-drawer>
@endcan
@endif

@if($open && $pendingItems->isNotEmpty())
@can('sales.confirm')
<x-drawer id="cobrar" title="Cobrar">
    @if($canSell)
    <form class="editForm" method="post" action="{{ route('pos.command', 'table-sell') }}">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
        <p>Por defeito cobra tudo o que está por resolver. Para dividir por itens, reduza as quantidades desta conta. Para dividir por pessoas, cobre e divida no pagamento.</p>
        @foreach($pendingItems as $item)
        <label class="amountRow" for="sell-{{ $item->id }}"><span>{{ $item->name }}<small>até {{ \App\Support\Money::quantityDisplay((string) $item->remaining()) }} {{ $item->unit }}</small></span><input class="form-control" id="sell-{{ $item->id }}" name="quantities[{{ $item->id }}]" inputmode="decimal" value="{{ \App\Support\Money::quantityInput((string) $item->remaining()) }}"></label>
        @endforeach
        @can('orders.create')
        <label class="toggleField"><input class="form-check-input" type="checkbox" data-discount-toggle>Aplicar desconto (exige autorização)</label>
        <fieldset class="editForm" data-discount-fields disabled hidden><legend class="visually-hidden">Desconto</legend>
            <div class="pair"><label for="discount-kind">Tipo<select class="form-select" id="discount-kind" name="discount_kind"><option value="amount">Valor (MZN)</option><option value="percent">Percentagem</option></select></label>
            <label for="discount-value">Desconto<input class="form-control" id="discount-value" name="discount_value" inputmode="decimal" required></label></div>
            <p>Aplica-se só às quantidades desta cobrança e é distribuído pelas linhas para devoluções futuras.</p>
            @include('pos.approval', ['prefix' => 'discount', 'approvalLabel' => 'responsável com competência de preços', 'reasonLabel' => 'Motivo do desconto'])
        </fieldset>
        @endcan
        <button class="btn payNow">Confirmar venda dos itens selecionados</button>
    </form>
    @else
    <section class="noContent">@include('ui.icon', ['name' => 'Wallet', 'size' => 44])<h3>Caixa fechado</h3><p>Para cobrar, abra uma sessão de caixa neste terminal.</p><a class="btn mainBtn" href="{{ route('pos.cash') }}">Abrir caixa</a></section>
    @endif
</x-drawer>
@endcan
@endif

<x-drawer id="atendimento" :title="$title">
    <dl class="details"><div><dt>Atendimento</dt><dd>#{{ $account->id }} · {{ $open ? 'Aberto' : 'Encerrado' }}</dd></div><div><dt>Aberto em</dt><dd>{{ $account->opened_at->timezone('Africa/Maputo')->format('d/m H:i') }}</dd></div>
        @if($account->guests)<div><dt>Pessoas</dt><dd>{{ $account->guests }}</dd></div>@endif
        @if($account->closed_at)<div><dt>Encerrado em</dt><dd>{{ $account->closed_at->timezone('Africa/Maputo')->format('d/m H:i') }}</dd></div>@endif
        <div><dt>Por cobrar</dt><dd>{{ \App\Support\Money::display($pendingCents) }}</dd></div></dl>
    @if($open && $isTable)
    @can('orders.create')
    <details class="fold" @if($account->tables->count() > 1) open @endif><summary>@include('ui.icon', ['name' => 'Table2'])Mesas deste atendimento</summary>
        @foreach($account->tables as $table)
        <div class="keyline"><strong>{{ $table->name }}</strong>@if($account->tables->count() > 1)<form method="post" action="{{ route('pos.command', 'table-release') }}">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}"><input type="hidden" name="table_id" value="{{ $table->id }}"><button class="btn linkBtn">Libertar</button></form>@endif</div>
        @endforeach
        @if($freeTables->isNotEmpty())
        <form class="inline" method="post" action="{{ route('pos.command', 'table-add') }}">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
            <label class="visually-hidden" for="join-table">Juntar mesa</label><select class="form-select" id="join-table" name="table_id">@foreach($freeTables as $table)<option value="{{ $table->id }}">{{ $table->name }}</option>@endforeach</select><button class="btn basic">Juntar mesa</button></form>
        @endif
        <p class="none">Libertar uma mesa não apaga consumos, vendas ou pagamentos.</p>
    </details>
    @if($pendingItems->isNotEmpty())
    <details class="fold"><summary>@include('ui.icon', ['name' => 'ArrowLeftRight'])Transferir itens para outro atendimento</summary>
        @if($targets->isEmpty())<p class="none">Não há outro atendimento aberto.</p>
        @else
        <form class="editForm" method="post" action="{{ route('pos.command', 'table-transfer') }}">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
            <label for="transfer-target">Destino<select class="form-select" id="transfer-target" name="target_account_id">@foreach($targets as $target)<option value="{{ $target->id }}">#{{ $target->id }} · {{ $target->label() }}</option>@endforeach</select></label>
            @foreach($pendingItems as $item)
            <label class="amountRow" for="transfer-{{ $item->id }}"><span>{{ $item->name }}<small>até {{ \App\Support\Money::quantityDisplay((string) $item->remaining()) }}</small></span><input class="form-control" id="transfer-{{ $item->id }}" name="quantities[{{ $item->id }}]" inputmode="decimal" placeholder="0"></label>
            @endforeach
            @include('pos.approval', ['prefix' => 'transfer', 'approvalLabel' => 'responsável com competência de transferência', 'reasonLabel' => 'Motivo da transferência'])
            <button class="btn mainBtn">Autorizar transferência</button>
        </form>
        @endif
    </details>
    @if($targets->isNotEmpty())
    <details class="fold"><summary>@include('ui.icon', ['name' => 'Layers'])Juntar este atendimento a outro</summary>
        <form class="editForm" method="post" action="{{ route('pos.command', 'table-merge') }}">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
            <p>Move as mesas e todos os itens por resolver. Vendas e pagamentos já feitos ficam neste atendimento, que tem de estar liquidado.</p>
            <label for="merge-target">Destino<select class="form-select" id="merge-target" name="target_account_id">@foreach($targets as $target)<option value="{{ $target->id }}">#{{ $target->id }} · {{ $target->label() }}</option>@endforeach</select></label>
            @include('pos.approval', ['prefix' => 'merge', 'approvalLabel' => 'responsável com competência de transferência', 'reasonLabel' => 'Motivo da junção'])
            <button class="btn mainBtn">Autorizar junção</button>
        </form>
    </details>
    @endif
    @endif
    @endcan
    @endif
    @if($open && $pendingItems->isNotEmpty())
    @can('orders.create')
    <details class="fold"><summary>@include('ui.icon', ['name' => 'Trash2'])Cancelar item não vendido</summary>
        <form class="editForm" method="post" action="{{ route('pos.command', 'table-cancel-item') }}">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
            <label for="cancel-item">Item<select class="form-select" id="cancel-item" name="item_id">@foreach($pendingItems as $item)<option value="{{ $item->id }}">{{ $item->name }} · por resolver {{ \App\Support\Money::quantityDisplay((string) $item->remaining()) }} {{ $item->unit }}</option>@endforeach</select></label>
            <div class="pair"><label for="cancel-quantity">Quantidade a cancelar<input class="form-control" id="cancel-quantity" name="quantity" inputmode="decimal" value="1" required></label>
            <label for="cancel-physical">Uso físico<select class="form-select" id="cancel-physical" name="physical_state" required><option value="">Selecione</option><option value="not_used">Ainda não usado</option><option value="used">Já usado</option></select></label></div>
            <label for="cancel-destination">Destino físico (obrigatório se já usado)<input class="form-control" id="cancel-destination" name="destination" maxlength="300"></label>
            @include('pos.approval', ['prefix' => 'cancel', 'reasonLabel' => 'Motivo do cancelamento'])
            <button class="btn dangerBtn">Autorizar cancelamento</button>
        </form>
    </details>
    @endcan
    @endif
    @if($open && $isTable)
    @can('sales.confirm')
    <div class="kMenu above"><button type="button" class="btn" data-open="encerrar">@include('ui.icon', ['name' => 'DoorOpen'])Encerrar atendimento e libertar mesas</button></div>
    @endcan
    @endif
</x-drawer>

@if($open && $isTable)
@can('sales.confirm')
<x-drawer id="encerrar" title="Encerrar atendimento">
    <form class="editForm" method="post" action="{{ route('pos.command', 'table-close') }}">@include('pos.key', ['version' => $account->version])<input type="hidden" name="account_id" value="{{ $account->id }}">
        <p>Exige todos os itens resolvidos, vendas liquidadas, nenhum pagamento por confirmar e os pedidos de cozinha entregues ou cancelados.</p>
        @include('pos.stock-shortage', ['prefix' => 'close-shortage'])
        <button class="btn mainBtn" @disabled($pendingItems->isNotEmpty() || $kitchenOpen)>Encerrar atendimento e libertar mesas</button>
        @if($pendingItems->isNotEmpty())<p>Ainda há itens por cobrar.</p>@elseif($kitchenOpen)<p>Ainda há pedidos na cozinha por entregar.</p>@endif
    </form>
</x-drawer>
@endcan
@endif
@endsection
