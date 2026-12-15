@extends('layouts.app')
@section('title', 'ERP · Sistema de Restaurante')
@section('content')
<div class="adm-shell">
    <aside class="adm-sidebar">
        <p class="eyebrow mb-3">ERP</p>
        <nav aria-label="ERP" class="nav flex-column gap-1">
            @can('stock.read')
            <a class="nav-link {{ request()->routeIs('erp.stock')?'active':'' }}" href="{{ route('erp.stock') }}">Stock por lote</a>
            <a class="nav-link {{ request()->routeIs('erp.movements')?'active':'' }}" href="{{ route('erp.movements') }}">Movimentos</a>
            <a class="nav-link {{ request()->routeIs('erp.counts*')?'active':'' }}" href="{{ route('erp.counts') }}">Contagens</a>
            @endcan
            @can('erp.purchases')<a class="nav-link {{ request()->routeIs('erp.purchases*')?'active':'' }}" href="{{ route('erp.purchases') }}">Compras</a>@endcan
            @can('purchases.manage')<a class="nav-link {{ request()->routeIs('erp.suppliers')?'active':'' }}" href="{{ route('erp.suppliers') }}">Fornecedores</a>@endcan
            @can('erp.recipes')<a class="nav-link {{ request()->routeIs('erp.recipes*')?'active':'' }}" href="{{ route('erp.recipes') }}">Receitas</a>@endcan
            @can('production.manage')<a class="nav-link {{ request()->routeIs('erp.production*')?'active':'' }}" href="{{ route('erp.production') }}">Produção</a>@endcan
            @can('erp.customers')<a class="nav-link {{ request()->routeIs('erp.customers*')?'active':'' }}" href="{{ route('erp.customers') }}">Clientes</a>@endcan
            @can('b2b.manage')<a class="nav-link {{ request()->routeIs('erp.b2b','erp.quotations*','erp.orders*')?'active':'' }}" href="{{ route('erp.b2b') }}">Cotações e encomendas</a>@endcan
            @can('erp.finance')<a class="nav-link {{ request()->routeIs('erp.finance')?'active':'' }}" href="{{ route('erp.finance') }}">Finanças</a>
            <a class="nav-link {{ request()->routeIs('erp.payables*')?'active':'' }}" href="{{ route('erp.payables') }}">Contas a pagar</a>@endcan
            @can('reports.read')<a class="nav-link {{ request()->routeIs('erp.reports')?'active':'' }}" href="{{ route('erp.reports') }}">Relatórios</a>@endcan
            @can('payments.reconcile')<a class="nav-link {{ request()->routeIs('erp.reconciliation')?'active':'' }}" href="{{ route('erp.reconciliation') }}">Reconciliação</a>@endcan
            @can('catalog.read')<a class="nav-link" href="{{ route('pos.catalog') }}">Produtos</a>@endcan
        </nav>
        <div class="small text-secondary mt-4 border-top pt-3">Quantidades na unidade base do produto. Custos em MZN pelo preço de compra de cada lote.</div>
    </aside>
    <section class="adm-content" aria-labelledby="page-title">
        <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap mb-3">
            <div><h1 class="h3 mb-2" id="page-title">@yield('heading')</h1><p class="text-secondary mb-0">@yield('description')</p></div>
            @yield('actions')
        </div>
        @php($stockStarted = \App\Models\Establishment::whereKey(auth()->user()->establishment_id)->value('stock_started_at'))
        <div class="alert alert-light border small">Ensaio do ERP · @if($stockStarted)Stock automático ativo desde {{ \Carbon\Carbon::parse($stockStarted)->timezone('Africa/Maputo')->format('d/m/Y H:i') }}: a cozinha consome ingredientes ao confirmar a preparação, o balcão ao confirmar a venda, e os produtos em stock saem na entrega ao cliente.@else Stock automático ainda desligado: só compras, entradas, transferências, ajustes, contagens e produção mexem no stock. O gerente ativa-o em «Stock por lote» depois do inventário de abertura.@endif</div>
        @yield('erp-content')
    </section>
</div>
@endsection
