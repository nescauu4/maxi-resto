{{-- Category chips, search and (with $multiplier) the "×N" chosen before tapping a product, as on a touch till. --}}
@php($categories = $products->pluck('category')->filter()->unique('id')->sortBy('name'))
<div class="pos-catalog-bar">
    <div class="pos-chips" role="group" aria-label="Categorias">
        <button type="button" class="pos-chip active" data-category-filter="">Todos</button>
        @foreach($categories as $category)<button type="button" class="pos-chip pos-tone-{{ $category->id % 8 }}" data-category-filter="{{ $category->id }}">{{ $category->name }}</button>@endforeach
    </div>
    <div class="pos-catalog-tools">
        <label class="visually-hidden" for="product-filter">Procurar produto</label><input class="form-control" type="search" id="product-filter" data-pos-filter placeholder="Procurar produto ou código…">
        @if($multiplier ?? true)
        <div class="pos-multiplier" data-multiplier hidden><button type="button" data-multiplier-step="-1" aria-label="Menos">−</button><output data-multiplier-value aria-live="polite">×1</output><button type="button" data-multiplier-step="1" aria-label="Mais">+</button></div>
        @endif
    </div>
</div>
