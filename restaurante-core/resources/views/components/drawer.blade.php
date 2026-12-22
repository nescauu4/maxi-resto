@props(['id', 'title', 'side' => 'right', 'open' => false])
{{-- Side panel of the approved design (DEC-025) on a native dialog; opened by data-open="id" or #id in the address, or on load when the form inside came back with errors. --}}
<dialog id="{{ $id }}" aria-labelledby="{{ $id }}-title" @if($open) data-open-now @endif {{ $attributes->class(['overlay', 'fromLeft' => $side === 'left']) }}>
    <section class="drawer">
        <div class="drawerTop"><h2 id="{{ $id }}-title">{{ $title }}</h2><button type="button" class="tool" data-close aria-label="Fechar painel" title="Fechar painel">@include('ui.icon', ['name' => 'X'])</button></div>
        <div class="drawerContent">{{ $slot }}</div>
    </section>
</dialog>
