@extends('layouts.app')
@section('title','Acesso não autorizado')
@section('content')
<h1 class="h3">Acesso não autorizado</h1>
<p class="text-secondary">A sua conta não tem permissão para esta operação.</p>
<a href="{{ url('/') }}" class="btn btn-dark">Voltar ao início</a>
@endsection
