@extends('layouts.app')
@section('title','Acesso não autorizado')
@section('content')
<section class="panel plainState">@include('ui.art', ['name' => 'box'])<h1>Acesso não autorizado</h1><p>A sua conta não tem permissão para esta operação.</p><div class="inline"><a class="btn mainBtn" href="{{ url('/') }}">Voltar ao início</a></div></section>
@endsection
