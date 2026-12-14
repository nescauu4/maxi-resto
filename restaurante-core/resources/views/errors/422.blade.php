@extends('layouts.app')
@section('title','Verifique os dados')
@section('content')
<h1 class="h3">Não foi possível registar</h1><p>{{ $exception->getMessage() ?: 'Verifique os dados antes de voltar a tentar.' }}</p>
<a class="btn btn-dark" href="{{ route('home') }}">Voltar ao início</a>
@endsection

