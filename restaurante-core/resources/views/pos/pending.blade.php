@extends('pos.layout')
@section('heading','Pagamentos por verificar')
@section('subheading','Pendentes não liquidam vendas. Abra a venda para confirmar um recebimento, rejeitar uma tentativa ou devolver uma divergência com autorização.')
@section('pos-content')
<div class="column">
<section class="panel"><div class="panelTop"><h2>Pagamentos digitais</h2><span class="counter">{{ $payments->total() }}</span></div>
<div class="tableBox"><table class="table gridTable"><thead><tr><th>Venda</th><th>Meio / conta</th><th>Referência</th><th>Montante</th><th>Estado</th></tr></thead><tbody>
@forelse($payments as $payment)<tr><td><a href="{{ route('pos.sales.show',$payment->sale_id) }}">#{{ $payment->sale_id }}</a></td><td>{{ __('pos.'.$payment->method) }} · {{ $payment->account->name }}</td><td>{{ $payment->external_reference }}</td><td><strong>{{ \App\Support\Money::display($payment->amount_cents) }}</strong></td><td><span class="flag {{ $payment->state === 'divergent' ? 'bad' : 'wait' }}">{{ __('pos.'.$payment->state) }}</span></td></tr>@empty<tr><td colspan="5" class="text-center text-secondary py-5">Sem pendências.</td></tr>@endforelse</tbody></table></div>{{ $payments->links() }}</section>
<section class="panel"><div class="panelTop"><h2>Reembolsos digitais por confirmar</h2><span class="counter">{{ $refunds->count() }}</span></div><div class="detailList">
@forelse($refunds as $refund)<a class="keyline" href="{{ route('pos.sales.show',$refund->sale_id) }}"><strong>Venda #{{ $refund->sale_id }} · Reembolso #{{ $refund->id }}</strong><span>{{ \App\Support\Money::display($refund->amount_cents) }} · {{ __('pos.'.$refund->method) }}</span></a>@empty<p class="none">Sem reembolsos pendentes.</p>@endforelse
</div></section>
</div>
@endsection
