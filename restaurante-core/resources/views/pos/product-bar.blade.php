{{-- Search and (with $multiplier) the "×N" chosen before tapping a product, as on a touch till. --}}
<div class="pos-search-row">
    <label class="pos-search" for="product-filter">@include('pos.icon', ['name' => 'search'])<span class="visually-hidden">Procurar produto</span><input type="search" id="product-filter" data-pos-filter placeholder="Procurar produto ou código" autocomplete="off"></label>
    @if($multiplier ?? true)
    <div class="pos-multiplier" data-multiplier hidden><span class="pos-multiplier-label">Quantidade</span><button type="button" data-multiplier-step="-1" aria-label="Menos">−</button><output data-multiplier-value aria-live="polite">×1</output><button type="button" data-multiplier-step="1" aria-label="Mais">+</button></div>
    @endif
</div>
