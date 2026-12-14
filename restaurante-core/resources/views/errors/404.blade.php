@extends('layouts.app')
@section('title','Página não encontrada')
@section('content')
<h1 class="h3">Página não encontrada</h1>
<p class="text-secondary">Verifique o endereço e tente novamente.</p>
<a href="{{ url('/') }}" class="btn btn-dark">Voltar ao início</a>
@endsection
