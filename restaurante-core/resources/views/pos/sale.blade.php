@extends('pos.layout')
@section('heading', 'Venda interna #'.$sale->id)
@section('ds', true)
@section('subheading', 'Documento interno de ensaio · não é fatura nem comprovativo fiscal')
@section('page-actions')
    @if($sale->credit() > 0)<span class="badge badge-purple">Crédito a devolver</span>@elseif($sale->balance() === 0)<span class="badge badge-green">Liquidada</span>@else<span class="badge badge-amber">Por liquidar</span>@endif
    <a class="btn btn-secondary" href="{{ route('pos.index') }}">@include('ui.icon', ['name' => 'back'])Voltar ao balcão</a>
@endsection
@section('pos-content')
@php
    $firstAmount = $split[0] ?? $sale->balance();
    $roundUp = fn (int $cents, int $step) => (int) (ceil($cents / $step) * $step);
@endphp
<div class="payment-layout">
<div class="stack">
    @if($sale->b2b_order_id || $sale->service_account_id)
    <div class="alert alert-info">@include('ui.icon', ['name' => 'info'])<div>
        @if($sale->b2b_order_id)Origem: <a href="{{ route('pos.b2b.show', $sale->b2b_order_id) }}">encomenda B2B {{ $sale->b2bOrder->reference() }} · {{ $sale->customer->name }}</a>@if($sale->credit_due_at) · <strong>crédito até {{ $sale->credit_due_at->format('d/m/Y') }}</strong>@endif @endif
        @if($sale->service_account_id)Origem: <a href="{{ route('pos.tables.show', $sale->service_account_id) }}">atendimento #{{ $sale->service_account_id }} · {{ $sale->serviceAccount->label() }}</a>@endif
    </div></div>
    @endif
    <section class="card">
        <header class="card-head"><h2>Produtos confirmados</h2></header>
        <div class="card-body"><div class="table-wrap"><table class="table align-middle">
            <thead><tr><th scope="col">Produto</th><th scope="col">Qtd.</th><th scope="col">Total</th></tr></thead>
            <tbody>@foreach($sale->lines as $line)<tr><td>{{ $line->name }}</td><td class="nowrap">{{ \App\Support\Money::quantityDisplay($line->quantity) }} {{ $line->unit }}</td><td class="nowrap">{{ \App\Support\Money::display($line->total_cents) }}</td></tr>@endforeach</tbody>
        </table></div></div>
    </section>
    <section class="card">
        <header class="card-head"><h2>Resumo da venda</h2></header>
        <div class="card-body">
            <div class="summary-line"><span>Venda original</span><strong>{{ \App\Support\Money::display($sale->total_cents) }}</strong></div>
            @if($sale->discount_cents > 0)<div class="summary-line"><span>Desconto incluído</span><strong>{{ \App\Support\Money::display($sale->discount_cents) }}</strong></div>@endif
            <div class="summary-line"><span>Correções comerciais</span><strong>{{ \App\Support\Money::display($sale->adjusted_cents) }}</strong></div>
            <div class="summary-line"><span>Total após correções</span><strong>{{ \App\Support\Money::display($sale->netTotal()) }}</strong></div>
            <div class="summary-line"><span>Recebido confirmado</span><strong>{{ \App\Support\Money::display($sale->paid_cents) }}</strong></div>
            <div class="summary-line"><span>Reembolsado da venda</span><strong>{{ \App\Support\Money::display($sale->refunded_cents) }}</strong></div>
            @if($sale->credit() > 0)<div class="summary-line"><span>Crédito a devolver</span><strong>{{ \App\Support\Money::display($sale->credit()) }}</strong></div>@endif
            <div class="summary-line summary-total"><span>Saldo por receber</span><strong>{{ \App\Support\Money::display($sale->balance()) }}</strong></div>
            @if($sale->balance() > 0)<p class="small muted mt-2">{{ $sale->service_account_id ? 'Pode receber em parcelas. O atendimento só é encerrado com esta venda liquidada.' : ($sale->credit_due_at ? 'Venda a crédito autorizado: pode receber em parcelas até ao vencimento.' : ($sale->b2b_order_id ? 'O sinal já foi aplicado. A mercadoria sai depois de liquidado o saldo.' : 'A entrega ao balcão exige liquidação. Crédito só existe para clientes B2B aprovados.')) }}</p>@endif
        </div>
    </section>
    <div class="balance-highlight"><div><small>Valor por receber</small><h2>Saldo da venda</h2></div><strong class="price-lg">{{ \App\Support\Money::display($sale->balance()) }}</strong></div>
    <section class="card">
        <header class="card-head"><h2>Pagamentos feitos</h2></header>
        <div class="card-body stack">
            @forelse($sale->payments as $payment)
            <article class="payment-entry">
                <div class="between"><strong>{{ __('pos.'.$payment->method) }} · {{ \App\Support\Money::display($payment->amount_cents) }}</strong><span class="badge {{ match($payment->state) { 'confirmed' => 'badge-green', 'pending' => 'badge-amber', 'divergent' => 'badge-red', default => '' } }}">{{ __('pos.'.$payment->state) }}</span></div>
                @if($payment->method === 'cash')<p class="small mt-2">Entregue: {{ \App\Support\Money::display($payment->tendered_cents) }} · <strong>Troco: {{ \App\Support\Money::display($payment->change_cents) }}</strong></p>
                @else<p class="small mt-2">{{ $payment->account->name }} · Ref. {{ $payment->external_reference }}</p>
                    @if($payment->state === 'pending' && $canReceive)@can('payments.verify')
                    <form class="stack mt-3" method="post" action="{{ route('pos.command','verify') }}">@include('pos.key')<input type="hidden" name="payment_id" value="{{ $payment->id }}">
                        <div><label class="form-label small" for="evidence-{{ $payment->id }}">Fonte independente verificada (sem dados bancários secretos)</label><input class="form-control" id="evidence-{{ $payment->id }}" name="evidence" minlength="5" maxlength="300" placeholder="Ex.: recebimento conferido no extrato do comerciante" required></div>
                        <label class="form-check"><input class="form-check-input" type="checkbox" name="verified" value="1" required><span class="form-check-label small">Verifiquei que o restaurante recebeu este montante.</span></label><button class="btn btn-secondary">Confirmar recebimento digital</button></form>@endcan
                    @elseif($payment->state === 'divergent')<p class="small mt-2">Excedente externo não alocado à venda. {{ $payment->refunded_cents === $payment->amount_cents ? 'Resolvido por reembolso integral.' : 'Pode ser devolvido com autorização do gerente.' }}</p>
                    @elseif($payment->verified_at)<p class="small muted mt-2">Verificado em {{ $payment->verified_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }} · {{ $payment->evidence }}</p>@endif
                @endif
                @include('pos.payment-correction')
            </article>
            @empty
            <div class="empty">Ainda não há pagamentos registados.</div>
            @endforelse
        </div>
    </section>
    @include('pos.refunds')
</div>

<div class="stack">
    <section class="card">
        <header class="card-head"><h2>{{ $canReceive && $sale->balance() > 0 ? 'Registar pagamento' : 'Receber pagamento' }}</h2>@if($canReceive && $sale->balance() > 0)<strong class="price" data-pay-due="{{ \App\Support\Money::input($sale->balance()) }}">{{ \App\Support\Money::display($sale->balance()) }}</strong>@endif</header>
        <div class="card-body">
        @if(!$canReceive)
            <div class="empty">@include('ui.icon', ['name' => 'cash'])<strong>Caixa fechado</strong><p>Abra uma sessão de caixa neste terminal para receber ou confirmar pagamentos.</p><a class="btn btn-primary" href="{{ route('pos.cash') }}">Abrir caixa</a></div>
        @elseif($sale->balance() > 0)
            @can('payments.record')
            <form class="stack" method="post" action="{{ route('pos.command','payment') }}" data-payment-form>@include('pos.key',['version'=>$sale->version])<input type="hidden" name="sale_id" value="{{ $sale->id }}">
                <fieldset class="methods"><legend class="sr-only">Meio de pagamento</legend>
                    @foreach(['cash' => ['cash', 'meal'], 'mpesa' => ['mobile', 'dessert'], 'emola' => ['mobile', 'weight'], 'card' => ['card', '']] as $method => [$icon, $tone])
                    <label class="method {{ $loop->first ? 'active' : '' }}"><input class="sr-only" type="radio" name="method" value="{{ $method }}" data-payment-method @checked($loop->first)><span class="icon-chip {{ $tone }}">@include('ui.icon', ['name' => $icon])</span>{{ __('pos.'.$method) }}</label>
                    @endforeach
                </fieldset>
                <div class="grid grid-2">
                    <div class="field"><label for="pay-amount">Montante a aplicar</label><span class="money-input"><input class="form-control" inputmode="decimal" name="amount" id="pay-amount" value="{{ \App\Support\Money::input($firstAmount) }}" required data-pay-amount><span>MZN</span></span></div>
                    <div class="field" data-cash-fields><label for="tendered">Dinheiro entregue</label><span class="money-input"><input class="form-control" inputmode="decimal" id="tendered" name="tendered" data-pay-tendered><span>MZN</span></span></div>
                </div>
                <div class="stack" data-cash-fields>
                    <div class="cash-quick" role="group" aria-label="Valores rápidos de dinheiro entregue">
                        @foreach([0, 100, 500, 1000] as $step)
                        @php($suggested = $step === 0 ? $firstAmount : $roundUp($firstAmount, $step))
                        <button type="button" class="btn {{ $step === 0 ? 'btn-soft' : 'btn-secondary' }}" data-cash-round="{{ $step }}" data-value="{{ \App\Support\Money::input($suggested) }}">{{ $step === 0 ? 'Exato' : \App\Support\Money::display($suggested) }}</button>
                        @endforeach
                    </div>
                    <div class="balance-highlight" data-pay-change-row hidden><span>Troco previsto</span><strong class="price-lg"><output data-pay-change>0,00 MZN</output></strong></div>
                    <p class="small muted">O troco é calculado pelo servidor a partir do dinheiro entregue e do montante aplicado.</p>
                </div>
                <div class="stack" data-digital-fields>
                    <div class="grid grid-2">
                        <div class="field"><label for="account">Conta recebedora</label><select class="form-select" id="account" name="account_id"><option value="">Selecione a conta</option>@foreach($accounts as $account)<option value="{{ $account->id }}" data-method="{{ $account->method }}">{{ __('pos.'.$account->method) }} · {{ $account->name }}</option>@endforeach</select></div>
                        <div class="field"><label for="external-reference">Referência externa</label><input class="form-control" id="external-reference" name="external_reference" maxlength="100" placeholder="Introduza a referência"></div>
                    </div>
                    <div class="alert alert-info">@include('ui.icon', ['name' => 'info'])<div><strong>Por verificar</strong> O digital fica pendente até o operador confirmar o recebimento e não liquida a venda. Não introduza número completo de cartão, CVV ou credenciais.</div></div>
                </div>
                <button class="btn btn-primary btn-lg w-100">Registar pagamento</button>
                <small class="muted">Documento interno de ensaio · não é fatura</small>
            </form>
            <details class="mt-3"><summary class="btn btn-secondary">Dividir por pessoas</summary>
                <form class="stack mt-3" method="get" action="{{ route('pos.sales.show', $sale) }}"><label class="form-label small" for="split-people">Número de pessoas</label>
                    <div class="layout-row"><input class="form-control" id="split-people" name="pessoas" inputmode="numeric" pattern="[0-9]*" value="{{ $people ?: '' }}" placeholder="Ex.: 3"><button class="btn btn-secondary">Calcular</button></div></form>
            </details>
            @if($split)<div class="alert alert-info mt-3" data-split><div><p>Saldo {{ \App\Support\Money::display($sale->balance()) }} ÷ {{ count($split) }}:</p>
                <ol class="mb-1 ps-3">@foreach($split as $parcel)<li>{{ \App\Support\Money::display($parcel) }}</li>@endforeach</ol>
                <p class="small">Os cêntimos restantes ficam nas primeiras parcelas. O montante acima está preenchido com a parcela seguinte; depois de cada pagamento, a divisão é recalculada sobre o saldo.</p></div></div>@endif
            @endcan
        @else
            <div class="alert {{ $sale->credit() > 0 ? 'alert-warn' : 'alert-success' }}">@include('ui.icon', ['name' => $sale->credit() > 0 ? 'warn' : 'check'])<div><strong>{{ $sale->credit() > 0 ? 'Crédito a devolver' : 'Venda liquidada' }}</strong> {{ $sale->credit() > 0 ? 'Existe crédito a devolver. Use o recebimento de origem para registar o reembolso.' : 'Não existe saldo por receber. Novo consumo deve originar outro pedido.' }}</div></div>
            <div class="grid grid-2 mt-3">
                @can('orders.create')@if(! $sale->service_account_id && ! $sale->b2b_order_id)<form method="post" action="{{ route('pos.command','order') }}">@include('pos.key')<button class="btn btn-primary w-100">@include('ui.icon', ['name' => 'plus'])Novo pedido</button></form>@endif @endcan
                <a class="btn btn-secondary" href="{{ route('pos.index') }}">Voltar ao balcão</a>
            </div>
        @endif
        </div>
    </section>
    @include('pos.receipt-card')
    @include('pos.corrections')
</div>
</div>
@endsection
