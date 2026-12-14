@extends('pos.layout')
@section('heading','Pagamentos por verificar')
@section('pos-content')
<p class="text-secondary">Pendentes não liquidam vendas. Abra a venda para confirmar um recebimento, rejeitar uma tentativa sem recebimento ou devolver uma divergência com autorização. Créditos para outra compra ainda não estão disponíveis.</p>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Venda</th><th>Meio / conta</th><th>Referência</th><th>Montante</th><th>Estado</th></tr></thead><tbody>
@forelse($payments as $payment)<tr><td><a href="{{ route('pos.sales.show',$payment->sale_id) }}">#{{ $payment->sale_id }}</a></td><td>{{ __('pos.'.$payment->method) }} · {{ $payment->account->name }}</td><td>{{ $payment->external_reference }}</td><td>{{ \App\Support\Money::display($payment->amount_cents) }}</td><td>{{ __('pos.'.$payment->state) }}</td></tr>@empty<tr><td colspan="5">Sem pendências.</td></tr>@endforelse</tbody></table></div>{{ $payments->links() }}
<h2 class="h5 mt-4">Reembolsos digitais por confirmar</h2>
@forelse($refunds as $refund)<p><a href="{{ route('pos.sales.show',$refund->sale_id) }}">Venda #{{ $refund->sale_id }} · Reembolso #{{ $refund->id }}</a> · {{ \App\Support\Money::display($refund->amount_cents) }} · {{ __('pos.'.$refund->method) }}</p>@empty<p class="text-secondary">Sem reembolsos pendentes.</p>@endforelse
@endsection

