@extends('layouts.app')
@section('title', 'QR das mesas · impressão')
@section('content')
<div class="d-print-none mb-4">
<h1 class="h4">QR das mesas</h1>
@if($base['error'])<div class="alert alert-danger" role="alert">{{ $base['error'] }}</div>@endif
@if($base['expected'])<div class="alert alert-warning" role="alert">O sistema está configurado para <strong>{{ $base['expected'] }}</strong> (HTTPS), mas o QR usaria <strong>{{ $base['url'] }}</strong>. Os telemóveis devem abrir o endereço do certificado: indique {{ $base['expected'] }}.</div>@endif
@if($base['local'])<div class="alert alert-warning" role="alert">O endereço <strong>{{ $base['url'] }}</strong> só funciona no próprio servidor: os telemóveis dos clientes não o conseguem abrir. Volte e indique o endereço do servidor na rede do restaurante.</div>@endif
<p class="small text-secondary">Endereço nos códigos: <strong>{{ $base['url'] }}</strong>. Teste um código com um telemóvel ligado à rede do restaurante antes de imprimir todos.</p>
<button type="button" class="btn btn-dark" data-print-now>Imprimir</button> <a class="btn btn-outline-dark" href="{{ route('adm.qr.index') }}">Voltar</a>
</div>
<div class="qr-print">
@forelse($codes as $code)
<figure>{!! $code['svg'] !!}<figcaption class="mt-2"><strong class="d-block fs-4">{{ $code['table']->name }}</strong><span class="small">Leia para ver o menu e pedir.<br>O pagamento é feito no caixa.</span></figcaption></figure>
@empty<p class="text-secondary">Nenhuma mesa ativa com QR emitido.</p>@endforelse
</div>
@endsection
