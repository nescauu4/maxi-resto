@extends('pos.layout')
@section('heading', 'Takeaway e entregas')
@section('page-actions')
@can('orders.create')<button type="button" class="btn basic" data-open="entrega">@include('ui.icon', ['name' => 'Bike'])Nova entrega</button><button type="button" class="btn mainBtn" data-open="takeaway">@include('ui.icon', ['name' => 'Plus'])Novo takeaway</button>@endcan
@endsection
@section('pos-content')
@php($stageClass = fn ($stage) => in_array($stage, ['ready', 'delivered', 'picked_up']) ? 'good' : 'blue')
<div class="column">
<section class="panel"><div class="panelTop"><h2>Pedidos em curso</h2><span class="counter">{{ $open->count() }}</span></div>
<div class="tableBox"><table class="table gridTable"><thead><tr><th>Pedido</th><th>Cliente</th><th>Previsão</th><th>Por cobrar</th><th>Estado</th></tr></thead><tbody>
@forelse($open as $account)
@php($stage = $account->stage())
<tr data-order="{{ $account->reference().$account->id }}"><td><a href="{{ route('pos.tables.show', $account) }}">{{ $account->reference() }}{{ $account->id }}</a><small class="d-block">{{ $account->channel === 'takeaway' ? 'Takeaway' : 'Entrega · '.$account->zone?->name }}</small></td>
<td>{{ $account->customer_name }}@if($account->contact)<small class="d-block">{{ $account->contact }}</small>@endif</td>
<td>{{ $account->expected_at?->timezone('Africa/Maputo')->format('H:i') ?? '—' }}</td>
<td><strong>{{ \App\Support\Money::display($account->items->sum(fn ($item) => $item->remainingCents())) }}</strong></td>
<td><span class="flag {{ $stageClass($stage) }}">{{ \App\Models\ServiceAccount::STAGES[$stage] }}</span></td></tr>
@empty<tr><td colspan="5" class="text-center text-secondary py-5">Nenhum pedido em curso.</td></tr>@endforelse
</tbody></table></div></section>
<section class="panel"><div class="panelTop"><h2>Concluídos hoje</h2><span class="counter">{{ $finished->count() }}</span></div>
<div class="detailList">
@forelse($finished as $account)<a class="keyline" href="{{ route('pos.tables.show', $account) }}"><strong>{{ $account->reference() }}{{ $account->id }} · {{ $account->customer_name }}</strong><span>{{ \App\Models\ServiceAccount::STAGES[$account->stage()] }} às {{ $account->closed_at->timezone('Africa/Maputo')->format('H:i') }}</span></a>
@empty<p class="none">Nenhum pedido concluído hoje.</p>@endforelse
</div></section>
</div>
@endsection
@can('orders.create')
@push('drawers')
<x-drawer id="takeaway" title="Novo takeaway"><form class="editForm" method="post" action="{{ route('pos.command', 'channel-open') }}">@include('pos.key')<input type="hidden" name="channel" value="takeaway">
<p>O cliente levanta no balcão com a referência do pedido; o contacto é facultativo.</p>
@include('pos.channel-fields', ['channel' => 'takeaway', 'account' => null])
<button class="btn mainBtn">Criar pedido takeaway</button></form></x-drawer>
<x-drawer id="entrega" title="Nova entrega">
@if($zones->isEmpty())<p>Não há zonas de entrega ativas. O administrador define zonas e taxas na administração.</p>
@else<form class="editForm" method="post" action="{{ route('pos.command', 'channel-open') }}">@include('pos.key')<input type="hidden" name="channel" value="delivery">
<p>Contacto, endereço e zona são obrigatórios. A taxa da zona entra como linha própria. O pedido é pago antes de sair.</p>
@include('pos.channel-fields', ['channel' => 'delivery', 'account' => null])
<button class="btn mainBtn">Criar pedido de entrega</button></form>@endif
</x-drawer>
@endpush
@endcan
