@extends('layouts.app')
@section('title','Não foi possível concluir')
@section('content')
<section class="panel plainState">@include('ui.art', ['name' => 'box'])<h1>Não foi possível concluir</h1><p>Ocorreu um erro. Contacte o responsável se o problema persistir.</p><div class="inline"><a class="btn mainBtn" href="{{ url('/') }}">Voltar ao início</a></div></section>
@endsection
