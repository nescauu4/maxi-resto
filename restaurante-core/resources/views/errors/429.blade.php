@extends('layouts.app')
@section('title','Aguarde um momento')
@section('content')
<h1 class="h3">Aguarde um momento</h1>
<p class="text-secondary">Demasiadas tentativas. Aguarde um minuto e tente novamente.</p>
<a href="{{ url('/') }}" class="btn btn-dark">Voltar ao início</a>
@endsection
