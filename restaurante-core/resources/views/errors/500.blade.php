@extends('layouts.app')
@section('title','Não foi possível concluir')
@section('content')
<h1 class="h3">Não foi possível concluir</h1>
<p class="text-secondary">Ocorreu um erro. Contacte o responsável se o problema persistir.</p>
<a href="{{ url('/') }}" class="btn btn-dark">Voltar ao início</a>
@endsection
