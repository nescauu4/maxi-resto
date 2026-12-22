@extends('layouts.app')
@section('title','Página não encontrada')
@section('content')
<section class="panel plainState">@include('ui.art', ['name' => 'box'])<h1>Página não encontrada</h1><p>Verifique o endereço e tente novamente.</p><div class="inline"><a class="btn mainBtn" href="{{ url('/') }}">Voltar ao início</a></div></section>
@endsection
