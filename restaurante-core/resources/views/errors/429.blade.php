@extends('layouts.app')
@section('title','Aguarde um momento')
@section('content')
<section class="panel plainState">@include('ui.art', ['name' => 'box'])<h1>Aguarde um momento</h1><p>Demasiadas tentativas. Aguarde um minuto e tente novamente.</p><div class="inline"><a class="btn mainBtn" href="{{ url('/') }}">Voltar ao início</a></div></section>
@endsection
