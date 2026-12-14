@extends('layouts.app')
@section('title','Sessão expirada')
@section('content')
<h1 class="h3">Sessão expirada</h1>
<p class="text-secondary">Volte a abrir a página e tente novamente.</p>
<a href="{{ url('/') }}" class="btn btn-dark">Voltar ao início</a>
@endsection
