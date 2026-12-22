{{-- Search, «×N» and category buttons over the product tiles ([data-pos-product]); the filtering is in resources/js/app.js. --}}
@php($sellable = $products->filter(fn ($product) => $prices[$product->id] ?? null))
@php($categories = $sellable->pluck('category')->filter()->unique('id')->sortBy('name'))
<div class="tillSearch">
    <label class="find" for="product-filter">@include('ui.icon', ['name' => 'Search'])<span class="visually-hidden">Pesquisar produto ou código</span><input type="search" id="product-filter" data-pos-filter placeholder="Pesquisar produto ou código" autocomplete="off"></label>
    @if($multiplier ?? false)<label class="mult" data-multiplier hidden>×N<input value="1" inputmode="numeric" data-multiplier-value aria-label="Quantidade antes de adicionar"></label>@endif
    {{ $slot ?? '' }}
</div>
<nav class="family" aria-label="Categorias">
    <button type="button" class="btn choice on" aria-pressed="true" data-category-filter="" data-category-label="Todos">@include('ui.icon', ['name' => 'LayoutGrid'])Todos</button>
    @foreach($categories as $category)
    <button type="button" class="btn choice" aria-pressed="false" data-category-filter="{{ $category->id }}" data-category-label="{{ $category->name }}">@include('ui.icon', ['name' => \App\Support\CategoryStyle::icon($category)]){{ $category->name }}</button>
    @endforeach
</nav>
