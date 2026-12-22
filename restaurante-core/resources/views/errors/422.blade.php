@extends('layouts.app')
@section('title','Verifique os dados')
@section('content')
<section class="panel plainState">@include('ui.art', ['name' => 'box'])<h1>Não foi possível registar</h1><p>{{ $exception->getMessage() ?: 'Verifique os dados antes de voltar a tentar.' }}</p><div class="inline">@if(url()->previous() !== url()->current())<a class="btn mainBtn" href="{{ url()->previous() }}">@include('ui.icon', ['name' => 'ArrowLeft'])Voltar e corrigir</a>@endif <a class="btn basic" href="{{ route('home') }}">Voltar ao início</a></div></section>
@endsection
