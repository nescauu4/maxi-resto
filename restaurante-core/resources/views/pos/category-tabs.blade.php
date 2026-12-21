{{-- Search and category tabs over the product buttons ([data-pos-product]); the filtering is in resources/js/app.js. --}}
@php($sellable = $products->filter(fn ($product) => $prices[$product->id] ?? null))
@php($categories = $sellable->pluck('category')->filter()->unique('id')->sortBy('name'))
<div class="product-controls">
    <label class="search" for="product-filter">@include('ui.icon', ['name' => 'search'])<span class="sr-only">Pesquisar produtos</span><input type="search" id="product-filter" data-pos-filter placeholder="Pesquisar por produto ou código…" autocomplete="off"></label>
    @if($multiplier ?? false)<label class="multiplier" data-multiplier hidden><strong>×N</strong><input value="1" inputmode="numeric" data-multiplier-value aria-label="Quantidade antes de adicionar"></label>@endif
</div>
<nav class="tabs category-tabs" aria-label="Categorias">
    <button type="button" class="tab active" aria-selected="true" data-category-filter="" data-category-label="Todos os produtos"><span class="icon-chip">@include('ui.icon', ['name' => 'tables'])</span>Todos</button>
    @foreach($categories as $category)
    @php($kind = \App\Support\CategoryStyle::of($category))
    <button type="button" class="tab" aria-selected="false" data-category-filter="{{ $category->id }}" data-category-label="{{ $category->name }}"><span class="icon-chip {{ $kind }}">@include('ui.icon', ['name' => $kind])</span>{{ $category->name }}</button>
    @endforeach
</nav>
