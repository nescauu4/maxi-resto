@extends('layouts.app')
@section('title','Operação precisa de revisão')
@section('content')
<section class="panel plainState">@include('ui.art', ['name' => 'box'])<h1>Reveja a operação</h1><p>{{ $exception->getMessage() ?: 'O registo mudou. Consulte o estado atual antes de voltar a tentar.' }}</p><div class="inline">@if(url()->previous() !== url()->current())<a class="btn mainBtn" href="{{ url()->previous() }}">@include('ui.icon', ['name' => 'ArrowLeft'])Voltar e rever</a>@endif <a class="btn basic" href="{{ route('home') }}">Ir para o início</a></div></section>
@endsection
