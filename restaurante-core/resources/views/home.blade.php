@extends('layouts.app')
@section('content')
<p class="eyebrow">ÁREA DA EQUIPA</p>
<h1 class="h2">{{ auth()->user()->establishment->name }}</h1>
<p class="text-secondary">Acesso autenticado ao sistema do restaurante.</p>
<div class="row g-4 mt-2">
    @can('cash.read')
    <div class="col-md-6 col-lg-4"><section class="workspace-card h-100"><h2 class="h5">POS · Balcão</h2><p class="text-secondary">Pedidos, vendas internas, caixa e pagamentos de ensaio.</p><a class="btn btn-dark" href="{{ route('pos.index') }}">Abrir POS</a></section></div>
    @endcan
    @can('orders.create')
    <div class="col-md-6 col-lg-4"><section class="workspace-card h-100"><h2 class="h5">MVL · Mesas no telemóvel</h2><p class="text-secondary">Abrir mesas, lançar pedidos, enviar para a cozinha e pedir a conta ao caixa.</p><a class="btn btn-dark" href="{{ route('mvl.index') }}">Abrir MVL</a></section></div>
    @endcan
    @can('kitchen.prepare')
    <div class="col-md-6 col-lg-4"><section class="workspace-card h-100"><h2 class="h5">Cozinha · KDS</h2><p class="text-secondary">Fila de preparação dos pedidos enviados pelas mesas.</p><a class="btn btn-dark" href="{{ route('kds.index') }}">Abrir cozinha</a></section></div>
    @endcan
    @can('erp.access')
    <div class="col-md-6 col-lg-4"><section class="workspace-card h-100"><h2 class="h5">ERP · Stock e compras</h2><p class="text-secondary">Compras, receções, lotes, transferências e contagens.</p><a class="btn btn-dark" href="{{ route('erp.index') }}">Abrir ERP</a></section></div>
    @endcan
    @can('catalog.read')
    <div class="col-md-6 col-lg-4"><section class="workspace-card h-100"><h2 class="h5">Catálogo</h2><p class="text-secondary">Produtos e preços do balcão.</p><a class="btn btn-outline-dark" href="{{ route('pos.catalog') }}">Ver catálogo</a></section></div>
    @endcan
    @can('adm.access')
    <div class="col-md-6 col-lg-4"><section class="workspace-card h-100"><h2 class="h5">Administração</h2><p class="text-secondary">Gere a equipa, a instalação e os acessos.</p><a class="btn btn-dark" href="{{ route('adm.index') }}">Abrir administração</a></section></div>
    @endcan
    <div class="col-md-6 col-lg-4"><section class="workspace-card h-100"><h2 class="h5">A minha conta</h2><p class="text-secondary">Mantenha o seu acesso protegido.</p><a class="btn btn-outline-dark" href="{{ route('password.edit') }}">Alterar palavra-passe</a></section></div>
</div>
<div class="mt-5 pt-3 border-top"><h2 class="h6">Desenvolvimento em curso</h2><p class="text-secondary small">POS completo, ERP (stock, receitas, B2B, financeiro e relatórios) e MVL da equipa (MVL-A) disponíveis para ensaio. Menu QR do cliente, chamadas e acesso offline (MVL-B a MVL-D) seguem nos próximos incrementos.</p></div>
@endsection

