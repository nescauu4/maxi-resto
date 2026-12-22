@extends('pos.layout')
@section('heading', 'Venda interna #'.$sale->id)
@section('pos-fill', true)
@section('pos-content')
@php
    $firstAmount = $split[0] ?? $sale->balance();
    $roundUp = fn (int $cents, int $step) => (int) (ceil($cents / $step) * $step);
@endphp
<main class="payScreen" id="conteudo">
<div class="payHeading"><a class="btn basic" href="{{ $sale->service_account_id ? route('pos.tables.show', $sale->service_account_id) : ($sale->b2b_order_id ? route('pos.b2b.show', $sale->b2b_order_id) : route('pos.index')) }}">@include('ui.icon', ['name' => 'ArrowLeft'])Voltar</a><h1>Pagamento</h1><span>Venda interna #{{ $sale->id }}</span>
    @if($sale->credit() > 0)<span class="flag blue">Crédito a devolver</span>@elseif($sale->balance() === 0)<span class="flag good">Liquidada</span>@else<span class="flag wait">Por liquidar</span>@endif</div>
<div class="payLayout">
<div class="column">
    <section class="panel">
        <div class="panelTop"><h2>Produtos confirmados</h2>@if($sale->b2b_order_id)<a href="{{ route('pos.b2b.show', $sale->b2b_order_id) }}">encomenda B2B {{ $sale->b2bOrder->reference() }} · {{ $sale->customer->name }}</a>@elseif($sale->service_account_id)<a href="{{ route('pos.tables.show', $sale->service_account_id) }}">atendimento #{{ $sale->service_account_id }} · {{ $sale->serviceAccount->label() }}</a>@else<span>Balcão</span>@endif</div>
        <div class="tableBox"><table class="table gridTable">
            <thead><tr><th scope="col">Produto</th><th scope="col">Qtd.</th><th scope="col">Total</th></tr></thead>
            <tbody>@foreach($sale->lines as $line)<tr><td>{{ $line->name }}</td><td>{{ \App\Support\Money::quantityDisplay($line->quantity) }} {{ $line->unit }}</td><td>{{ \App\Support\Money::display($line->total_cents) }}</td></tr>@endforeach</tbody>
        </table></div>
        <div class="detailList">
            <div class="keyline"><span>Venda original</span><strong>{{ \App\Support\Money::display($sale->total_cents) }}</strong></div>
            @if($sale->discount_cents > 0)<div class="keyline"><span>Desconto incluído</span><strong>{{ \App\Support\Money::display($sale->discount_cents) }}</strong></div>@endif
            @if($sale->adjusted_cents > 0)<div class="keyline"><span>Correções comerciais</span><strong>{{ \App\Support\Money::display($sale->adjusted_cents) }}</strong></div>
            <div class="keyline"><span>Total após correções</span><strong>{{ \App\Support\Money::display($sale->netTotal()) }}</strong></div>@endif
            <div class="keyline"><span>Recebido</span><strong>{{ \App\Support\Money::display($sale->paid_cents) }}</strong></div>
            <div class="keyline"><span>Reembolsado da venda</span><strong>{{ \App\Support\Money::display($sale->refunded_cents) }}</strong></div>
            @if($sale->credit() > 0)<div class="keyline"><span>Crédito a devolver</span><strong>{{ \App\Support\Money::display($sale->credit()) }}</strong></div>@endif
            @if($sale->credit_due_at)<div class="keyline"><span>Crédito autorizado até</span><strong>{{ $sale->credit_due_at->format('d/m/Y') }}</strong></div>@endif
        </div>
        <div class="due"><div class="keyline"><span>Por receber</span><strong>{{ \App\Support\Money::display($sale->balance()) }}</strong></div></div>
    </section>
    <section class="panel">
        <div class="panelTop"><h2>Pagamentos feitos</h2><span class="counter">{{ $sale->payments->count() }}</span></div>
        <div class="detailList">
            @forelse($sale->payments as $payment)
            <article class="entry">
                <div class="keyline"><strong>{{ __('pos.'.$payment->method) }} · {{ \App\Support\Money::display($payment->amount_cents) }}</strong><em class="flag {{ match($payment->state) { 'confirmed' => 'good', 'pending' => 'wait', 'divergent' => 'bad', default => 'grey' } }}">{{ __('pos.'.$payment->state) }}</em></div>
                @if($payment->method === 'cash')<p>Entregue: {{ \App\Support\Money::display($payment->tendered_cents) }} · <strong>Troco: {{ \App\Support\Money::display($payment->change_cents) }}</strong></p>
                @else<p>{{ $payment->account->name }} · Ref. {{ $payment->external_reference }}</p>
                    @if($payment->state === 'pending' && $canReceive)@can('payments.verify')
                    <form class="editForm" method="post" action="{{ route('pos.command','verify') }}">@include('pos.key')<input type="hidden" name="payment_id" value="{{ $payment->id }}">
                        <label for="evidence-{{ $payment->id }}">Fonte independente verificada (sem dados bancários secretos)<input class="form-control" id="evidence-{{ $payment->id }}" name="evidence" minlength="5" maxlength="300" placeholder="Ex.: talão do terminal POS aprovado" required></label>
                        <label class="toggleField"><input class="form-check-input" type="checkbox" name="verified" value="1" required>Verifiquei que o restaurante recebeu este montante.</label><button class="btn mainBtn">Confirmar recebimento digital</button></form>@endcan
                    @elseif($payment->state === 'divergent')<p>Excedente externo não alocado à venda. {{ $payment->refunded_cents === $payment->amount_cents ? 'Resolvido por reembolso integral.' : 'Pode ser devolvido com autorização do gerente.' }}</p>
                    @elseif($payment->verified_at)<p>Verificado em {{ $payment->verified_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }} · {{ $payment->evidence }}</p>@endif
                @endif
                @include('pos.payment-correction')
            </article>
            @empty
            <p class="none">Ainda não há pagamentos registados.</p>
            @endforelse
        </div>
    </section>
    @include('pos.refunds')
</div>
<div class="column">
    <section class="panel payBox">
        @if(!$canReceive)
        <div class="noContent">@include('ui.icon', ['name' => 'Wallet', 'size' => 44])<h3>Caixa fechado</h3><p>Abra uma sessão de caixa neste terminal para receber ou confirmar pagamentos.</p><a class="btn mainBtn" href="{{ route('pos.cash') }}">Abrir caixa</a></div>
        @elseif($sale->balance() > 0)
        @can('payments.record')
        <form method="post" action="{{ route('pos.command','payment') }}" data-payment-form>@include('pos.key',['version'=>$sale->version])<input type="hidden" name="sale_id" value="{{ $sale->id }}">
            <div class="panelTop"><h2>Meio de pagamento</h2></div>
            <div class="payMethods" role="radiogroup" aria-label="Meio de pagamento">
                @foreach(['cash' => 'Banknote', 'mpesa' => 'Smartphone', 'emola' => 'SmartphoneNfc', 'card' => 'CreditCard'] as $method => $icon)
                <label class="btn choice method {{ $loop->first ? 'on' : '' }}"><input class="visually-hidden" type="radio" name="method" value="{{ $method }}" data-payment-method @checked($loop->first)>@include('ui.icon', ['name' => $icon]){{ __('pos.'.$method) }}</label>
                @endforeach
            </div>
            <label class="cashGiven" for="pay-amount">Montante a aplicar (MZN)<input class="form-control" inputmode="decimal" name="amount" id="pay-amount" value="{{ \App\Support\Money::input($firstAmount) }}" required data-pay-amount></label>
            <div data-cash-fields>
                <label class="cashGiven" for="tendered">Dinheiro entregue (MZN)<input class="form-control" inputmode="decimal" id="tendered" name="tendered" data-pay-tendered></label>
                <div class="quick" role="group" aria-label="Valores rápidos de dinheiro entregue">
                    @foreach([0, 100, 500, 1000] as $step)
                    @php($suggested = $step === 0 ? $firstAmount : $roundUp($firstAmount, $step))
                    <button type="button" class="btn basic" data-cash-round="{{ $step }}" data-value="{{ \App\Support\Money::input($suggested) }}">{{ $step === 0 ? 'Valor exato' : \App\Support\Money::display($suggested) }}</button>
                    @endforeach
                </div>
                <div class="cashReturn" data-pay-change-row hidden><div class="keyline"><span>Troco</span><strong><output data-pay-change>0,00 MZN</output></strong></div></div>
            </div>
            <div class="editForm" data-digital-fields>
                <label for="account">Conta<select class="form-select" id="account" name="account_id"><option value="">Selecione a conta</option>@foreach($accounts as $account)<option value="{{ $account->id }}" data-method="{{ $account->method }}">{{ __('pos.'.$account->method) }} · {{ $account->name }}</option>@endforeach</select></label>
                <label for="external-reference">Referência externa<input class="form-control" id="external-reference" name="external_reference" maxlength="100" placeholder="Referência da operação"></label>
                <p>O cliente paga no terminal POS ou para a conta do restaurante. Copie a referência do talão ou da mensagem; o pagamento fica pendente até confirmar que o dinheiro entrou. Nunca escreva o número do cartão, CVV ou PIN.</p>
            </div>
            @if($invoicing && ! $currentInvoice)<details class="fold" @if($sale->invoice_name || $errors->hasAny(['invoice_name', 'invoice_nuit', 'invoice_address'])) open @endif><summary>@include('ui.icon', ['name' => 'ReceiptText'])Fatura com nome ou NUIT</summary><div class="editForm">@include('pos.invoice-customer', ['prefix' => 'pay'])</div></details>@endif
            <button class="btn payNow">@include('ui.icon', ['name' => 'Check'])Registar pagamento</button>
            @if($invoicing)@if(! $currentInvoice && ! $invoiceProblem)<p class="fine">{{ \App\Support\OperatingMode::rehearsing() ? 'Modo ensaio · a fatura sai marcada «ENSAIO», sem valor fiscal' : 'A fatura sai quando a venda ficar toda paga' }}</p>@endif
            @else<p class="fine">@rehearsal Modo ensaio · @endrehearsal Documento interno, não é fatura</p>@endif
        </form>
        <p class="fine">{{ $sale->service_account_id ? 'Pode receber em parcelas. O atendimento só é encerrado com esta venda liquidada.' : ($sale->credit_due_at ? 'Venda a crédito autorizado: pode receber em parcelas até ao vencimento.' : ($sale->b2b_order_id ? 'O sinal já foi aplicado. A mercadoria sai depois de liquidado o saldo.' : 'A entrega ao balcão exige liquidação. Crédito só existe para clientes B2B aprovados.')) }}</p>
        <details class="fold" @if($split) open @endif><summary>@include('ui.icon', ['name' => 'Users'])Dividir por pessoas</summary>
            <form class="inline" method="get" action="{{ route('pos.sales.show', $sale) }}"><label class="visually-hidden" for="split-people">Número de pessoas</label><input class="form-control" id="split-people" name="pessoas" inputmode="numeric" pattern="[0-9]*" value="{{ $people ?: '' }}" placeholder="Número de pessoas"><button class="btn basic">Calcular</button></form>
            @if($split)<div data-split><p>Saldo {{ \App\Support\Money::display($sale->balance()) }} ÷ {{ count($split) }}:</p><ol>@foreach($split as $parcel)<li>{{ \App\Support\Money::display($parcel) }}</li>@endforeach</ol>
            <p>Os cêntimos restantes ficam nas primeiras parcelas. O montante acima está preenchido com a parcela seguinte; depois de cada pagamento, a divisão é recalculada sobre o saldo.</p></div>@endif
        </details>
        @endcan
        @else
        <div class="success">@include('ui.icon', ['name' => $sale->credit() > 0 ? 'CircleAlert' : 'CircleCheck', 'size' => 44])<h3>{{ $sale->credit() > 0 ? 'Crédito a devolver' : 'Venda liquidada' }}</h3><p>{{ $sale->credit() > 0 ? 'Existe crédito a devolver. Use o recebimento de origem para registar o reembolso.' : 'Não existe saldo por receber. Novo consumo deve originar outro pedido.' }}</p></div>
        @can('orders.create')@if(! $sale->service_account_id && ! $sale->b2b_order_id)<form method="post" action="{{ route('pos.command','order') }}">@include('pos.key')<button class="btn mainBtn w-100">@include('ui.icon', ['name' => 'Plus'])Novo pedido</button></form>@endif @endcan
        @endif
    </section>
    @includeWhen($invoicing || $invoices->isNotEmpty(), 'pos.invoice-card')
    @include('pos.receipt-card')
    @include('pos.corrections')
</div>
</div>
</main>
@endsection
