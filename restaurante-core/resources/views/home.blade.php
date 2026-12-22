@extends('layouts.backoffice')
@section('title', 'Início · Sistema de Restaurante')
@section('stage')
@php
    $user = auth()->user();
    $money = fn (int $cents) => \App\Support\Money::display($cents);
    $modules = array_filter([
        $user->can('cash.read') ? ['Monitor', 'Ponto de', 'Venda', 'pos.index', 'Balcão, mesas, takeaway e caixa', 'till'] : null,
        $user->can('orders.create') ? ['Smartphone', 'Mesas no', 'Telemóvel', 'mvl.index', 'Abrir mesas, lançar pedidos e pedir a conta', 'phone'] : null,
        $user->can('kitchen.prepare') ? ['ChefHat', 'Pedidos da', 'Cozinha', 'kds.index', 'Fila de preparação', 'monitor'] : null,
        $user->can('erp.access') ? ['Boxes', 'Stock e', 'Compras', 'erp.index', 'Compras, lotes, receitas e contagens', 'manage'] : null,
        $user->can('catalog.read') ? ['ShoppingBag', 'Catálogo de', 'Produtos', 'pos.catalog', 'Produtos e preços', 'box'] : null,
        $user->can('adm.access') ? ['LayoutDashboard', 'Sistema e', 'Equipa', 'adm.index', 'Equipa, instalação e acessos', 'admin'] : null,
        ['LockKeyhole', 'A minha', 'Conta', 'password.edit', 'Alterar a palavra-passe', 'monitor'],
    ]);
@endphp
@if($figures)
@php($hasSales = array_sum($figures['chart']['current']) + array_sum($figures['chart']['previous']) > 0)
@if($hasSales)
<section class="homeChart" aria-labelledby="chart-title">
    <div class="panelTop"><h2 id="chart-title">Vendas líquidas · últimos 7 dias</h2><span class="unitCode">MZN</span></div>
    <div class="chartKey"><span><i class="keyColor color0"></i>Últimos 7 dias · {{ $money(array_sum($figures['chart']['current'])) }}</span><span><i class="keyColor color4"></i>7 dias anteriores · {{ $money(array_sum($figures['chart']['previous'])) }}</span></div>
    <div class="plot"><canvas role="img" aria-label="Vendas líquidas por dia; os valores estão na tabela abaixo" data-sales-chart="{{ json_encode($figures['chart']) }}"></canvas><div class="chartHint" data-chart-hint hidden></div></div>
    <details class="fold"><summary>@include('ui.icon', ['name' => 'List'])Ver em tabela</summary>
        <div class="tableBox"><table class="table gridTable"><thead><tr><th scope="col">Dia</th><th scope="col" class="text-end">Vendas líquidas</th><th scope="col" class="text-end">Mesmo dia da semana anterior</th></tr></thead><tbody>
        @foreach($figures['days'] as [$day, $current, $previous])<tr><td>{{ $day->format('d/m/Y') }}</td><td class="text-end">{{ $money($current) }}</td><td class="text-end">{{ $money($previous) }}</td></tr>@endforeach
        </tbody></table></div></details>
</section>
@else
<a class="blankChart" href="{{ route('erp.reports') }}">@include('ui.art', ['name' => 'chart'])<strong>Sem informação disponível</strong></a>
@endif
<div class="dashGroup">
    <a class="dashCard" href="{{ route('erp.reports') }}">@include('ui.icon', ['name' => 'ChartNoAxesCombined', 'size' => 24]) Mais <b>Vendidos</b> <small>&nbsp;|&nbsp; Hoje</small>
        @if($figures['sold'])<ol>@foreach($figures['sold'] as [$name, $quantity, $net])<li><span>{{ $name }}</span><small>{{ \App\Support\Money::quantityDisplay($quantity) }}</small><b>{{ $money($net) }}</b></li>@endforeach</ol>
        @else<section>@include('ui.art', ['name' => 'monitor'])<b>Sem informação disponível</b></section>@endif</a>
    <a class="dashCard" href="{{ route('erp.reports') }}">@include('ui.icon', ['name' => 'BadgeCheck', 'size' => 24]) Mais <b>Rentáveis</b> <small>&nbsp;|&nbsp; Hoje</small>
        @if($figures['margins'])<ol>@foreach($figures['margins'] as [$name, $margin, $percent])<li><span>{{ $name }}</span><small>{{ $percent === null ? '' : str_replace('.', ',', $percent).' %' }}</small><b>{{ $money($margin) }}</b></li>@endforeach</ol>
        @else<section>@include('ui.art', ['name' => 'monitor'])<b>Sem informação disponível</b></section>@endif</a>
    <a class="dashCard" href="{{ route('erp.reports') }}">@include('ui.icon', ['name' => 'TrendingUp', 'size' => 24]) Últimos <b>6 meses</b>
        @if(array_sum(array_column($figures['months'], 1)) > 0)<ol class="tight">@foreach(array_reverse($figures['months']) as [$month, $net])<li><span>{{ ['', 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'][$month->month] }}</span><b>{{ $money($net) }}</b></li>@endforeach</ol>
        @else<section>@include('ui.art', ['name' => 'monitor'])<b>Sem informação disponível</b></section>@endif</a>
</div>
@endif
@unless($figures)
<div class="dashGroup">
    @foreach($modules as [$icon, $first, $second, $route, $text, $art])
    <a class="dashCard" href="{{ route($route) }}">@include('ui.icon', ['name' => $icon, 'size' => 24]) {{ $first }} <b>{{ $second }}</b><section>@include('ui.art', ['name' => $art, 'size' => $art === 'monitor' ? 88 : ($art === 'box' ? 110 : 56)])<b>{{ $text }}</b></section></a>
    @endforeach
</div>
@endunless
@if($kitchen !== null)
<section class="ticker withTabs" aria-label="Pedidos da cozinha">
    <h2>COZINHA <em>Hoje</em></h2>
    <div>Nova<b>{{ $kitchen['pending'] ?? 0 }}</b></div>
    <div>Preparação<b>{{ $kitchen['preparing'] ?? 0 }}</b></div>
    <div>Pronta<b>{{ $kitchen['ready'] ?? 0 }}</b></div>
    <div>Entregue<b>{{ $kitchen['delivered'] }}</b></div>
</section>
@endif
@endsection
