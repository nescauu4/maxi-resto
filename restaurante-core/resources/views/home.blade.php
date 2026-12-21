@extends('layouts.app')
@section('content')
@php
    $modules = array_filter([
        auth()->user()->can('cash.read') ? ['counter', 'pos.index', 'POS · Balcão', 'Pedidos, vendas internas, caixa e pagamentos de ensaio.'] : null,
        auth()->user()->can('orders.create') ? ['mobile', 'mvl.index', 'MVL · Mesas no telemóvel', 'Abrir mesas, lançar pedidos, enviar para a cozinha e pedir a conta ao caixa.'] : null,
        auth()->user()->can('kitchen.prepare') ? ['kitchen', 'kds.index', 'Cozinha · KDS', 'Fila de preparação dos pedidos enviados pelas mesas.'] : null,
        auth()->user()->can('erp.access') ? ['chart', 'erp.index', 'ERP · Stock e compras', 'Compras, receções, lotes, transferências e contagens.'] : null,
        auth()->user()->can('catalog.read') ? ['catalog', 'pos.catalog', 'Catálogo', 'Produtos e preços do balcão.'] : null,
        auth()->user()->can('adm.access') ? ['settings', 'adm.index', 'Administração', 'Gere a equipa, a instalação e os acessos.'] : null,
        ['user', 'password.edit', 'A minha conta', 'Alterar a palavra-passe e manter o acesso protegido.'],
    ]);
@endphp
<div class="ds">
    <div class="page-head">
        <div><h1>{{ auth()->user()->establishment->name }}</h1><p>Área da equipa · {{ now('Africa/Maputo')->format('d/m/Y H:i') }}</p></div>
        <div class="layout-row"><span class="badge badge-green">Sessão de {{ auth()->user()->name }}</span></div>
    </div>
    <div class="section-title"><h2>Módulos disponíveis</h2></div>
    <div class="module-grid">
        @foreach($modules as [$icon, $route, $title, $text])
        <a class="card module" href="{{ route($route) }}"><span class="icon-chip">@include('ui.icon', ['name' => $icon])</span><h2>{{ $title }}</h2><p>{{ $text }}</p><span class="link">Abrir @include('ui.icon', ['name' => 'forward'])</span></a>
        @endforeach
    </div>
    <p class="small muted mt-5">POS, ERP (stock, receitas, B2B, financeiro e relatórios), MVL e TVs disponíveis para ensaio. Documento interno: não emite faturas.</p>
</div>
@endsection
