@extends('layouts.app')
@section('title', 'ERP · Sistema de Restaurante')
@section('content')
<div class="adm-shell">
    <aside class="adm-sidebar">
        <p class="eyebrow mb-3">ERP · STOCK</p>
        <nav aria-label="ERP" class="nav flex-column gap-1">
            @can('stock.read')
            <a class="nav-link {{ request()->routeIs('erp.stock')?'active':'' }}" href="{{ route('erp.stock') }}">Stock por lote</a>
            <a class="nav-link {{ request()->routeIs('erp.movements')?'active':'' }}" href="{{ route('erp.movements') }}">Movimentos</a>
            <a class="nav-link {{ request()->routeIs('erp.counts*')?'active':'' }}" href="{{ route('erp.counts') }}">Contagens</a>
            @endcan
            @can('erp.purchases')<a class="nav-link {{ request()->routeIs('erp.purchases*')?'active':'' }}" href="{{ route('erp.purchases') }}">Compras</a>@endcan
            @can('purchases.manage')<a class="nav-link {{ request()->routeIs('erp.suppliers')?'active':'' }}" href="{{ route('erp.suppliers') }}">Fornecedores</a>@endcan
            @can('catalog.read')<a class="nav-link" href="{{ route('pos.catalog') }}">Produtos</a>@endcan
        </nav>
        <div class="small text-secondary mt-4 border-top pt-3">Quantidades na unidade base do produto. Custos em MZN pelo preço de compra de cada lote.</div>
    </aside>
    <section class="adm-content" aria-labelledby="page-title">
        <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap mb-3">
            <div><h1 class="h3 mb-2" id="page-title">@yield('heading')</h1><p class="text-secondary mb-0">@yield('description')</p></div>
            @yield('actions')
        </div>
        <div class="alert alert-light border small">Ensaio do ERP-B · O stock muda por receção de compras, entradas aprovadas, transferências, desperdícios, ajustes e contagens. As vendas e a cozinha ainda não descontam ingredientes (receitas no ERP-C).</div>
        @yield('erp-content')
    </section>
</div>
@endsection
