@extends('cliente.layout')
@section('title', 'Rever o pedido')
@section('session'){{ $session->table->name }} · código <strong>{{ $session->code }}</strong>@endsection
@section('content')
<div class="heading"><div><h1>Rever o pedido</h1></div><div class="headActions"><a class="btn basic" href="{{ route('cliente.index') }}">@include('ui.icon', ['name' => 'ArrowLeft'])Voltar ao menu</a></div></div>
@if($changed)<div class="notice wait" role="alert">@include('ui.icon', ['name' => 'CircleAlert'])<div>O preço de um ou mais produtos mudou enquanto revia o pedido. Confira os valores novos antes de enviar.</div></div>@endif
<form method="post" action="{{ route('cliente.store') }}">@csrf<input type="hidden" name="command_key" value="{{ $commandKey }}">
<section class="panel"><div class="panelTop"><h2>Produtos</h2></div>
<div class="detailList">
@foreach($lines as $line)
@php($s = $line['snapshot'])
<article class="entry"><div class="keyline"><strong>{{ \App\Support\Money::quantityDisplay($s['quantity']) }} {{ $s['unit'] }} {{ $s['name'] }}</strong><strong>{{ \App\Support\Money::display($s['total_cents']) }}</strong></div>
<p>{{ \App\Support\Money::unitDisplay($s['unit_price']) }} MZN por {{ $s['unit'] }}@if($line['changed']) · <strong class="text-danger">preço alterado</strong>@endif</p>
@if($line['note'])<p>{{ $line['note'] }}</p>@endif
<input type="hidden" name="items[{{ $line['product']->id }}][quantity]" value="{{ \App\Support\Money::quantityInput($s['quantity']) }}">
<input type="hidden" name="items[{{ $line['product']->id }}][note]" value="{{ $line['note'] }}">
<input type="hidden" name="items[{{ $line['product']->id }}][price_version]" value="{{ $s['price_version'] }}"></article>
@endforeach
</div>
<div class="due"><div class="keyline"><span>Total</span><strong>{{ \App\Support\Money::display(collect($lines)->sum(fn ($line) => $line['snapshot']['total_cents'])) }}</strong></div></div>
</section>
<p class="none">O pedido fica à espera da aprovação do garçom. Só depois vai para a cozinha.</p>
<div class="phoneBar"><button class="btn payNow">@include('ui.icon', ['name' => 'Send'])Enviar pedido</button></div>
</form>
@endsection
