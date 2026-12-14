@extends('layouts.app')
@section('title','Operação precisa de revisão')
@section('content')
<h1 class="h3">Reveja a operação</h1><p>{{ $exception->getMessage() ?: 'O registo mudou. Consulte o estado atual antes de voltar a tentar.' }}</p>
<a class="btn btn-dark" href="{{ route('pos.index') }}">Voltar ao balcão</a>
@endsection

