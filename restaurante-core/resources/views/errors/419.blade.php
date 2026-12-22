@extends('layouts.app')
@section('title','Sessão expirada')
@section('content')
<section class="panel plainState">@include('ui.art', ['name' => 'box'])<h1>Sessão expirada</h1><p>Volte a abrir a página e tente novamente.</p><div class="inline"><a class="btn mainBtn" href="{{ url('/') }}">Voltar ao início</a></div></section>
@endsection
