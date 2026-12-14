@extends('pos.layout')
@section('heading', 'Takeaway e entregas')
@section('pos-content')
@php($stageClass = fn ($stage) => in_array($stage, ['ready', 'delivered', 'picked_up']) ? 'status-active' : '')
<div class="row g-4">
<div class="col-lg-7">
<section class="workspace-card mb-4"><h2 class="h5">Pedidos em curso</h2>
<div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Pedido</th><th>Cliente</th><th>Previsão</th><th>Estado</th><th class="text-end">Por cobrar</th></tr></thead><tbody>
@forelse($open as $account)
@php($stage = $account->stage())
<tr data-order="{{ $account->reference().$account->id }}"><td><a href="{{ route('pos.tables.show', $account) }}" class="fw-semibold">{{ $account->reference() }}{{ $account->id }}</a><span class="d-block small text-secondary">{{ $account->channel === 'takeaway' ? 'Takeaway' : 'Entrega · '.$account->zone?->name }}</span></td>
<td>{{ $account->customer_name }}@if($account->contact)<span class="d-block small text-secondary">{{ $account->contact }}</span>@endif</td>
<td>{{ $account->expected_at?->timezone('Africa/Maputo')->format('H:i') ?? '—' }}</td>
<td><span class="status-pill {{ $stageClass($stage) }}">{{ \App\Models\ServiceAccount::STAGES[$stage] }}</span></td>
<td class="text-end">{{ \App\Support\Money::display($account->items->sum(fn ($item) => $item->remainingCents())) }}</td></tr>
@empty<tr><td colspan="5" class="text-secondary">Nenhum pedido em curso.</td></tr>@endforelse
</tbody></table></div></section>
<section class="workspace-card"><h2 class="h6">Concluídos hoje</h2>
@forelse($finished as $account)<a class="d-flex justify-content-between border-top py-2 text-decoration-none" href="{{ route('pos.tables.show', $account) }}"><span>{{ $account->reference() }}{{ $account->id }} · {{ $account->customer_name }}</span><span class="text-secondary">{{ \App\Models\ServiceAccount::STAGES[$account->stage()] }} às {{ $account->closed_at->timezone('Africa/Maputo')->format('H:i') }}</span></a>
@empty<p class="small text-secondary mb-0">Nenhum pedido concluído hoje.</p>@endforelse
</section>
</div>
<aside class="col-lg-5">
@can('orders.create')
<section class="workspace-card mb-4"><h2 class="h5">Novo takeaway</h2><p class="small text-secondary">O cliente levanta no balcão com a referência T-…; contacto facultativo.</p>
<form method="post" action="{{ route('pos.command', 'channel-open') }}">@include('pos.key')<input type="hidden" name="channel" value="takeaway">
@include('pos.channel-fields', ['channel' => 'takeaway', 'account' => null])
<button class="btn btn-dark w-100 mt-3">Criar pedido takeaway</button></form></section>
<section class="workspace-card"><h2 class="h5">Nova entrega</h2>
@if($zones->isEmpty())<p class="text-secondary mb-0">Não há zonas de entrega ativas. O administrador define zonas e taxas no ADM.</p>
@else
<p class="small text-secondary">Contacto, endereço e zona são obrigatórios. A taxa da zona entra como linha própria. O pedido é pago antes de sair.</p>
<form method="post" action="{{ route('pos.command', 'channel-open') }}">@include('pos.key')<input type="hidden" name="channel" value="delivery">
@include('pos.channel-fields', ['channel' => 'delivery', 'account' => null])
<button class="btn btn-dark w-100 mt-3">Criar pedido de entrega</button></form>
@endif
</section>
@endcan
</aside>
</div>
@endsection
