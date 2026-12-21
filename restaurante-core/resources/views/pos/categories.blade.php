{{-- Category filter for the product buttons («Todos» + one per category, each with its colour). --}}
@php($sellable = $products->filter(fn ($product) => $prices[$product->id] ?? null))
@php($categories = $sellable->pluck('category')->filter()->unique('id')->sortBy('name'))
<div class="pos-cats" role="group" aria-label="Categorias">
    <button type="button" class="pos-cat active" data-category-filter="" aria-pressed="true"><span class="pos-cat-dot"></span><span class="pos-cat-name">Todos</span><span class="pos-cat-count">{{ $sellable->count() }}</span></button>
    @foreach($categories as $category)
    <button type="button" class="pos-cat pos-tone-{{ $category->id % 8 }}" data-category-filter="{{ $category->id }}" aria-pressed="false"><span class="pos-cat-dot"></span><span class="pos-cat-name">{{ $category->name }}</span><span class="pos-cat-count">{{ $sellable->where('category_id', $category->id)->count() }}</span></button>
    @endforeach
</div>
