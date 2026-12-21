@extends('pos.layout')
@section('heading','Venda interna #'.$sale->id)
@section('pos-content')
<div class="row g-4"><section class="col-lg-7"><div class="workspace-card">
<div class="d-flex justify-content-between gap-3"><h2 class="h5">Produtos confirmados</h2><span class="status-pill">{{ $sale->credit() > 0 ? 'Crédito a devolver' : ($sale->balance() === 0 ? 'Liquidada' : 'Por liquidar') }}</span></div>
<p class="small text-secondary">Documento interno de ensaio · Não é fatura nem comprovativo fiscal.</p>
@if($sale->b2b_order_id)<p class="small">Origem: <a href="{{ route('pos.b2b.show', $sale->b2b_order_id) }}">encomenda B2B {{ $sale->b2bOrder->reference() }} · {{ $sale->customer->name }}</a>@if($sale->credit_due_at) · <strong>crédito até {{ $sale->credit_due_at->format('d/m/Y') }}</strong>@endif</p>@endif
@if($sale->service_account_id)<p class="small">Origem: <a href="{{ route('pos.tables.show', $sale->service_account_id) }}">atendimento #{{ $sale->service_account_id }} · {{ $sale->serviceAccount->label() }}</a></p>@endif
<div class="table-responsive"><table class="table"><thead><tr><th>Produto</th><th>Quantidade</th><th>Total</th></tr></thead><tbody>@foreach($sale->lines as $line)<tr><td>{{ $line->name }}</td><td>{{ \App\Support\Money::quantityDisplay($line->quantity) }} {{ $line->unit }}</td><td class="text-nowrap">{{ \App\Support\Money::display($line->total_cents) }}</td></tr>@endforeach</tbody></table></div>
<dl class="row"><dt class="col-6">Venda original</dt><dd class="col-6 text-end">{{ \App\Support\Money::display($sale->total_cents) }}</dd>
@if($sale->discount_cents > 0)<dt class="col-6">Desconto incluído</dt><dd class="col-6 text-end">{{ \App\Support\Money::display($sale->discount_cents) }}</dd>@endif
<dt class="col-6">Correções comerciais</dt><dd class="col-6 text-end">{{ \App\Support\Money::display($sale->adjusted_cents) }}</dd>
<dt class="col-6">Total após correções</dt><dd class="col-6 text-end">{{ \App\Support\Money::display($sale->netTotal()) }}</dd>
<dt class="col-6">Recebido confirmado</dt><dd class="col-6 text-end">{{ \App\Support\Money::display($sale->paid_cents) }}</dd>
<dt class="col-6">Reembolsado da venda</dt><dd class="col-6 text-end">{{ \App\Support\Money::display($sale->refunded_cents) }}</dd>
<dt class="col-6">Saldo por receber</dt><dd class="col-6 text-end fw-bold">{{ \App\Support\Money::display($sale->balance()) }}</dd>
@if($sale->credit() > 0)<dt class="col-6">Crédito a devolver</dt><dd class="col-6 text-end fw-bold">{{ \App\Support\Money::display($sale->credit()) }}</dd>@endif</dl>
@if($sale->balance() > 0)<p class="small mb-0">{{ $sale->service_account_id ? 'Pode receber em parcelas. O atendimento só é encerrado com esta venda liquidada.' : ($sale->credit_due_at ? 'Venda a crédito autorizado: pode receber em parcelas até ao vencimento.' : ($sale->b2b_order_id ? 'O sinal já foi aplicado. A mercadoria sai depois de liquidado o saldo.' : 'A entrega ao balcão exige liquidação. Crédito só existe para clientes B2B aprovados.')) }}</p>@endif
</div>
<h2 class="h5 mt-4">Pagamentos</h2>
@forelse($sale->payments as $payment)<section class="workspace-card mb-3">
<div class="d-flex justify-content-between gap-2"><strong>{{ __('pos.'.$payment->method) }} · {{ \App\Support\Money::display($payment->amount_cents) }}</strong><span>{{ __('pos.'.$payment->state) }}</span></div>
@if($payment->method === 'cash')<p class="small mb-0 mt-2">Entregue: {{ \App\Support\Money::display($payment->tendered_cents) }} · <strong>Troco: {{ \App\Support\Money::display($payment->change_cents) }}</strong></p>
@else<p class="small mt-2 mb-0">{{ $payment->account->name }} · Ref. {{ $payment->external_reference }}</p>
@if($payment->state === 'pending' && $canReceive)@can('payments.verify')
<form class="mt-3" method="post" action="{{ route('pos.command','verify') }}">@include('pos.key')<input type="hidden" name="payment_id" value="{{ $payment->id }}">
<label class="form-label small" for="evidence-{{ $payment->id }}">Fonte independente verificada (sem dados bancários secretos)</label><input class="form-control" id="evidence-{{ $payment->id }}" name="evidence" minlength="5" maxlength="300" placeholder="Ex.: recebimento conferido no extrato do comerciante" required>
<label class="form-check mt-2"><input class="form-check-input" type="checkbox" name="verified" value="1" required><span class="form-check-label small">Verifiquei que o restaurante recebeu este montante.</span></label><button class="btn btn-outline-dark mt-2">Confirmar recebimento digital</button></form>@endcan
@elseif($payment->state === 'divergent')<p class="small mt-2 mb-0">Excedente externo não alocado à venda. {{ $payment->refunded_cents === $payment->amount_cents ? 'Resolvido por reembolso integral.' : 'Pode ser devolvido com autorização do gerente.' }}</p>
@elseif($payment->verified_at)<p class="small text-secondary mt-2 mb-0">Verificado em {{ $payment->verified_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }} · {{ $payment->evidence }}</p>@endif
@endif @include('pos.payment-correction')</section>@empty<p class="text-secondary">Sem pagamentos registados.</p>@endforelse
@include('pos.refunds')
</section>
<aside class="col-lg-5"><section class="pos-pay mb-4">
@if(!$canReceive)<h2 class="h5">Receber pagamento</h2><p>Abra uma sessão de caixa neste terminal para receber ou confirmar pagamentos.</p><a class="btn btn-dark" href="{{ route('pos.cash') }}">Abrir caixa</a>
@elseif($sale->balance() > 0)
<div class="pos-pay-due"><span>Por receber · venda #{{ $sale->id }}</span><strong data-pay-due="{{ \App\Support\Money::input($sale->balance()) }}">{{ \App\Support\Money::display($sale->balance()) }}</strong></div>
@can('payments.record')
<form method="post" action="{{ route('pos.command','payment') }}" data-payment-form>@include('pos.key',['version'=>$sale->version])<input type="hidden" name="sale_id" value="{{ $sale->id }}">
<fieldset class="pos-methods"><legend class="visually-hidden">Meio de pagamento</legend>
@foreach(['cash' => 'banknote', 'mpesa' => 'mobile', 'emola' => 'mobile', 'card' => 'card'] as $method => $icon)<label class="pos-method"><input type="radio" name="method" value="{{ $method }}" data-payment-method @checked($loop->first)><span>@include('pos.icon', ['name' => $icon]){{ __('pos.'.$method) }}</span></label>@endforeach
</fieldset>
<label class="form-label small mt-3" for="pay-amount">Montante a aplicar (MZN)</label><input class="form-control form-control-lg pos-amount" inputmode="decimal" name="amount" id="pay-amount" value="{{ \App\Support\Money::input($split[0] ?? $sale->balance()) }}" required data-keypad-target data-pay-amount>
<div data-cash-fields>
<label class="form-label small mt-3" for="tendered">Dinheiro entregue (MZN)</label><input class="form-control form-control-lg pos-amount" inputmode="decimal" id="tendered" name="tendered" data-keypad-target data-keypad-default data-pay-tendered>
<div class="pos-quick" role="group" aria-label="Valores rápidos"><button type="button" data-cash-exact>Exato</button>@foreach([50, 100, 200, 500, 1000] as $note)<button type="button" data-cash-quick="{{ $note }}">{{ $note }}</button>@endforeach</div>
<p class="pos-change" data-pay-change-row hidden>Troco <output data-pay-change>0,00 MZN</output></p>
<div class="pos-keypad" data-keypad aria-label="Teclado numérico">@foreach(['7','8','9','4','5','6','1','2','3','.','0'] as $key)<button type="button" data-key="{{ $key }}">{{ $key === '.' ? ',' : $key }}</button>@endforeach<button type="button" data-key="back" aria-label="Apagar">⌫</button></div>
<p class="small text-secondary mt-2 mb-0">O troco é calculado pelo servidor a partir do dinheiro entregue e do montante aplicado.</p>
</div>
<div data-digital-fields><label class="form-label small mt-3" for="account">Conta recebedora</label><select class="form-select mb-3" id="account" name="account_id"><option value="">Selecione a conta</option>@foreach($accounts as $account)<option value="{{ $account->id }}" data-method="{{ $account->method }}">{{ __('pos.'.$account->method) }} · {{ $account->name }}</option>@endforeach</select>
<label class="form-label small" for="external-reference">Referência externa</label><input class="form-control" id="external-reference" name="external_reference" maxlength="100">
<p class="small text-secondary mt-2">O digital fica pendente até o operador confirmar o recebimento. Não introduza número completo de cartão, CVV ou credenciais.</p></div>
<button class="pos-charge mt-3">Registar pagamento</button></form>
<details class="mt-3"><summary class="small">Dividir o saldo por pessoas</summary>
<form class="mt-2" method="get" action="{{ route('pos.sales.show', $sale) }}"><label class="form-label small" for="split-people">Número de pessoas</label>
<div class="d-flex gap-2"><input class="form-control form-control-sm" id="split-people" name="pessoas" inputmode="numeric" pattern="[0-9]*" value="{{ $people ?: '' }}" placeholder="Ex.: 3"><button class="btn btn-outline-secondary btn-sm">Calcular</button></div></form></details>
@if($split)<div class="border rounded p-2 mt-3 small" data-split><p class="mb-1">Saldo {{ \App\Support\Money::display($sale->balance()) }} ÷ {{ count($split) }}:</p>
<ol class="mb-1 ps-3">@foreach($split as $parcel)<li>{{ \App\Support\Money::display($parcel) }}</li>@endforeach</ol>
<p class="text-secondary mb-0">Os cêntimos restantes ficam nas primeiras parcelas. O montante acima está preenchido com a parcela seguinte; depois de cada pagamento, a divisão é recalculada sobre o saldo.</p></div>@endif
@endcan
@else
<div class="pos-paid"><strong>{{ $sale->credit() > 0 ? 'Crédito a devolver' : 'Venda liquidada' }}</strong>
<p class="mb-0">{{ $sale->credit() > 0 ? 'Existe crédito a devolver. Use o recebimento de origem para registar o reembolso.' : 'Não existe saldo por receber. Novo consumo deve originar outro pedido.' }}</p></div>
@can('orders.create')@if(! $sale->service_account_id && ! $sale->b2b_order_id)<form method="post" action="{{ route('pos.command','order') }}">@include('pos.key')<button class="pos-charge mt-3">Novo pedido</button></form>@endif @endcan
<a class="btn btn-outline-dark w-100 mt-2" href="{{ route('pos.index') }}">Voltar ao balcão</a>
@endif
</section>@include('pos.receipt-card')@include('pos.corrections')</aside></div>
@endsection

