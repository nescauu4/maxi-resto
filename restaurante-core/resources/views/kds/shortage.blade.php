@extends('layouts.app')
@section('title', 'Cozinha · Falta de stock')
@section('content')
<div class="heading"><div><h1>Falta de ingrediente</h1><p>Pedido #{{ $ticket->number }} · {{ $ticket->label }}</p></div></div>
<section class="panel"><div class="panelTop"><h2>@include('ui.icon', ['name' => 'CircleAlert'])Autorização do gerente</h2></div>
<div class="detailList">@foreach($ticket->lines as $line)@if($line->attached()->isPositive())<div class="keyline"><span>{{ $line->name }}</span><strong>{{ \App\Support\Money::quantityDisplay((string) $line->attached()) }} {{ $line->unit }}</strong></div>@endif @endforeach</div>
<div class="pad"><form class="editForm" method="post" action="{{ route('kds.command', 'start') }}">@include('pos.key', ['version' => $ticket->version])<input type="hidden" name="ticket_id" value="{{ $ticket->id }}">
<p>Sem stock suficiente o pedido não começa. Se o gerente confirmar que o ingrediente existe (ou que se usa outra origem), a diferença fica registada como falta com custo provisório, para regularizar no ERP.</p>
@include('pos.approval', ['prefix' => 'shortage', 'approvalLabel' => 'gerente', 'reasonLabel' => 'Motivo da falta'])
<div class="inline"><button class="btn mainBtn">Confirmar preparação com falta autorizada</button><a class="btn basic" href="{{ route('kds.index') }}">Voltar à fila</a></div></form></div>
</section>
@endsection
