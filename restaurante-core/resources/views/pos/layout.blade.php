@extends('layouts.app')
@section('title', 'POS · Sistema de Restaurante')
@section('content')
<div class="d-flex justify-content-between gap-3 align-items-start flex-wrap mb-4">
<div><p class="eyebrow mb-1">PONTO DE VENDA</p><h1 class="h3 mb-0">@yield('heading','Balcão')</h1></div>
<nav class="d-flex gap-2 flex-wrap" aria-label="Navegação POS">
@can('cash.read')<a class="btn btn-outline-secondary" href="{{ route('pos.index') }}">Balcão</a><a class="btn btn-outline-secondary" href="{{ route('pos.tables') }}">Mesas</a><a class="btn btn-outline-secondary" href="{{ route('pos.channels') }}">Takeaway e entregas</a><a class="btn btn-outline-secondary" href="{{ route('pos.cash') }}">Caixa</a><a class="btn btn-outline-secondary" href="{{ route('pos.pending') }}">Pendentes</a><a class="btn btn-outline-secondary" href="{{ route('pos.b2b') }}">Encomendas B2B</a><a class="btn btn-outline-secondary" href="{{ route('pos.payouts') }}">Saídas de caixa</a>@endcan
<a class="btn btn-outline-secondary" href="{{ route('pos.catalog') }}">Catálogo</a>
</nav></div>
<div class="alert alert-light border small">Ensaio operacional · Vendas e correções internas, sem emissão fiscal. O stock só se move depois de o gerente o ativar no ERP. Pagamento na entrega ainda não está disponível.</div>
@yield('pos-content')
@endsection

