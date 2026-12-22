@extends('erp.layout')
@section('heading','Receitas')
@section('description','O que cada produto consome, por versão. Uma receita em vigor não se altera: uma mudança é uma nova versão.')
@section('erp-content')
<div class="panel tableBox mb-3"><div class="panelTop"><h2>Produtos e receitas</h2></div><table class="table gridTable"><thead><tr><th>Produto</th><th>Como sai do stock</th><th>Receita em vigor</th><th>Local</th><th></th></tr></thead><tbody>
@forelse($products as $p)<tr>
<td><a class="rowLink" href="{{ route('erp.recipes.show',$p->id) }}">{{ $p->name }}</a><br><small class="text-secondary">{{ $p->code }} · {{ $p->base_unit }}</small></td>
<td>@if($p->stock_tracked)<span class="flag grey">Produto em stock</span><br><small class="text-secondary">Sai ele próprio na entrega{{ $p->activeRecipe ? '; a receita serve a produção' : '' }}</small>@elseif($p->activeRecipe)<span class="flag good">Consome ingredientes</span><br><small class="text-secondary">Na confirmação da preparação</small>@else<span class="text-secondary">Sem efeito no stock</span>@endif</td>
<td>@if($p->activeRecipe)Versão {{ $p->activeRecipe->number }} · rende {{ \App\Support\Money::quantityDisplay($p->activeRecipe->yield_quantity) }} {{ $p->base_unit }}@else<span class="text-secondary">—</span>@endif @if(isset($drafts[$p->id]))<br><small class="text-warning-emphasis">Rascunho por ativar</small>@endif</td>
<td>{{ $p->stockLocation?->name ?? '—' }}</td>
<td class="text-end"><a class="rowGo" href="{{ route('erp.recipes.show',$p->id) }}" aria-label="Abrir {{ $p->name }}">@include('ui.icon', ['name' => 'ChevronRight'])</a></td></tr>
@empty<tr><td colspan="5" class="text-center text-secondary py-5">Ainda não há produtos de venda ou de stock no catálogo.</td></tr>@endforelse
</tbody></table></div>{{ $products->links() }}
<p class="small text-secondary">O local de saída/consumo de cada produto define-se no catálogo. Produtos com «Controla stock» saem como eles próprios; os restantes, com receita, consomem os ingredientes.</p>
@endsection
