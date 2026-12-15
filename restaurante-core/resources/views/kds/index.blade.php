@extends('layouts.app')
@section('title', 'Cozinha · Sistema de Restaurante')
@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
<div><p class="eyebrow mb-1">COZINHA · {{ $device->name }}</p><h1 class="h3 mb-0">Fila de preparação</h1></div>
<div class="d-flex gap-2 flex-wrap align-items-center">
<span class="small text-secondary" data-kds-status aria-live="polite">Atualiza sozinho a cada 10 segundos.</span>
<button type="button" class="btn btn-outline-dark" data-kds-sound aria-pressed="false">Ativar som</button>
<button type="button" class="btn btn-outline-secondary" data-kds-sound-test>Testar som</button>
<form method="post" action="{{ route('kds.unbind') }}">@csrf @method('delete')<button class="btn btn-outline-secondary">Desvincular ecrã</button></form>
</div></div>
<p class="small text-secondary">«Confirmar preparação» marca o início do pedido e, com o stock automático ativo, desconta uma vez os ingredientes da receita. «Pronto» e a entrega não descontam de novo. Se faltar stock, o pedido só começa com a autorização do gerente.</p>
<div data-kds-board-wrapper data-kds-url="{{ route('kds.board') }}">@include('kds.board')</div>
@endsection
