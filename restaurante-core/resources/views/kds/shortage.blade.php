@extends('layouts.app')
@section('title', 'Cozinha · Falta de stock')
@section('content')
<div class="workspace-card" style="max-width:720px">
<p class="eyebrow mb-1">COZINHA · FALTA DE STOCK</p>
<h1 class="h4">Pedido #{{ $ticket->number }} · {{ $ticket->label }}</h1>
<ul>@foreach($ticket->lines as $line)@if($line->attached()->isPositive())<li>{{ \App\Support\Money::quantityDisplay((string) $line->attached()) }}{{ $line->unit === 'un' ? '×' : ' '.$line->unit }} {{ $line->name }}</li>@endif @endforeach</ul>
<p class="small text-secondary">Sem stock suficiente o pedido não começa. Se o gerente confirmar que o ingrediente existe (ou que se usa outra origem), a diferença fica registada como falta com custo provisório, para regularizar no ERP.</p>
<form method="post" action="{{ route('kds.command', 'start') }}">@include('pos.key', ['version' => $ticket->version])<input type="hidden" name="ticket_id" value="{{ $ticket->id }}">
@include('pos.approval', ['prefix' => 'shortage', 'approvalLabel' => 'gerente', 'reasonLabel' => 'Motivo da falta'])
<div class="d-flex gap-2 mt-3"><button class="btn btn-dark btn-lg">Confirmar preparação com falta autorizada</button><a class="btn btn-outline-secondary btn-lg" href="{{ route('kds.index') }}">Voltar à fila</a></div></form>
</div>
@endsection
