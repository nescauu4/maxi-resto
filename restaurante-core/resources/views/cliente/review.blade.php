@extends('cliente.layout')
@section('title', 'Rever o pedido')
@section('session'){{ $session->table->name }} · código <strong>{{ $session->code }}</strong>@endsection
@section('content')
<h1 class="h4">Rever o pedido</h1>
@if($changed)<div class="alert alert-warning" role="alert">O preço de um ou mais produtos mudou enquanto revia o pedido. Confira os valores novos antes de enviar.</div>@endif
<form method="post" action="{{ route('cliente.store') }}">@csrf<input type="hidden" name="command_key" value="{{ $commandKey }}">
<section class="workspace-card mb-3"><h2 class="visually-hidden">Produtos</h2>
<ul class="list-unstyled mb-0">
@foreach($lines as $line)
@php($s = $line['snapshot'])
<li class="border-bottom py-2"><div class="d-flex justify-content-between gap-2"><span><strong>{{ \App\Support\Money::quantityDisplay($s['quantity']) }} {{ $s['unit'] }}</strong> {{ $s['name'] }}</span><span class="text-nowrap">{{ \App\Support\Money::display($s['total_cents']) }}</span></div>
<span class="small text-secondary d-block">{{ \App\Support\Money::unitDisplay($s['unit_price']) }} MZN por {{ $s['unit'] }}@if($line['changed']) · <strong class="text-danger">preço alterado</strong>@endif</span>
@if($line['note'])<span class="small d-block">{{ $line['note'] }}</span>@endif
<input type="hidden" name="items[{{ $line['product']->id }}][quantity]" value="{{ \App\Support\Money::quantityInput($s['quantity']) }}">
<input type="hidden" name="items[{{ $line['product']->id }}][note]" value="{{ $line['note'] }}">
<input type="hidden" name="items[{{ $line['product']->id }}][price_version]" value="{{ $s['price_version'] }}"></li>
@endforeach
</ul>
<p class="mt-3 mb-0 d-flex justify-content-between"><span>Total</span><strong>{{ \App\Support\Money::display(collect($lines)->sum(fn ($line) => $line['snapshot']['total_cents'])) }}</strong></p>
</section>
<p class="small text-secondary">O pedido fica à espera da aprovação do garçom. Só depois vai para a cozinha. O pagamento é feito no caixa.</p>
<button class="btn btn-dark btn-lg w-100 mb-2">Enviar pedido</button>
</form>
<a class="btn btn-outline-dark w-100" href="{{ route('cliente.index') }}">Voltar ao menu</a>
@endsection
