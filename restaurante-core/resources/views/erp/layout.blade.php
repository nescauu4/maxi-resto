@extends('layouts.backoffice')
@section('title', 'ERP · Sistema de Restaurante')
@section('stage')
<div class="heading"><div><h1 id="page-title">@yield('heading')</h1>@hasSection('description')<p>@yield('description')</p>@endif</div><div class="headActions">@yield('actions')</div></div>
@yield('erp-content')
@php($stockStarted = \App\Models\Establishment::whereKey(auth()->user()->establishment_id)->value('stock_started_at'))
@unless(request()->routeIs('erp.invoices*'))<p class="footNote">Quantidades na unidade base do produto; custos em MZN pelo preço de compra de cada lote. @if($stockStarted)Stock automático ativo desde {{ \Carbon\Carbon::parse($stockStarted)->timezone('Africa/Maputo')->format('d/m/Y H:i') }}: a cozinha consome ingredientes ao confirmar a preparação, o balcão ao confirmar a venda, e os produtos em stock saem na entrega ao cliente.@else Stock automático ainda desligado: só compras, entradas, transferências, ajustes, contagens e produção mexem no stock. O gerente ativa-o em «Stock por lote» depois do inventário de abertura.@endif</p>@endunless
@endsection
