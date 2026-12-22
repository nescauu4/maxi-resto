@extends('pos.layout')
@section('heading','Encomendas B2B')
@section('pos-content')
<p class="text-secondary">Encomendas aceites no ERP. Aqui recebe-se o sinal, regista-se cada entrega (parcial ou total) e entrega-se a mercadoria depois de paga ou, se o cliente tiver crédito, logo.</p>
<div class="panel tableBox"><div class="panelTop"><h2>Encomendas abertas</h2></div><table class="table gridTable"><thead><tr><th>Encomenda</th><th>Cliente</th><th>Previsão</th><th>Por entregar</th><th>Sinal disponível</th><th>Estado</th><th></th></tr></thead><tbody>
@forelse($orders as $o)<tr><td><a class="rowLink" href="{{ route('pos.b2b.show',$o->id) }}">{{ $o->reference() }}</a></td><td>{{ $o->customer->name }}</td><td>{{ $o->expected_at?->format('d/m/Y') ?? '—' }}</td><td>{{ \App\Support\Money::display($o->remainingCents()) }}</td><td>{{ \App\Support\Money::display($o->availableDeposit()) }}</td>
<td>{{ \App\Models\B2bOrder::STATES[$o->state] }}{{ $o->isOpen() ? '' : ' · entrega por levantar' }}</td><td class="text-end"><a class="rowGo" href="{{ route('pos.b2b.show',$o->id) }}" aria-label="Abrir {{ $o->reference() }}">@include('ui.icon', ['name' => 'ChevronRight'])</a></td></tr>
@empty<tr><td colspan="7" class="text-center text-secondary py-5">Não há encomendas B2B abertas.</td></tr>@endforelse
</tbody></table></div>
@endsection
