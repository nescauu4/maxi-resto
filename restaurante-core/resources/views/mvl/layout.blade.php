@extends('layouts.app')
@section('title', 'MVL · Sistema de Restaurante')
@section('bare', true)
@push('head')
<link rel="manifest" href="{{ route('pwa.manifest') }}"><meta name="theme-color" content="#06687c">
<link rel="apple-touch-icon" href="{{ asset('icons/equipa-192.png') }}"><meta name="pwa-scope" content="{{ route('mvl.index', absolute: false) }}" data-sw="{{ route('pwa.sw') }}">
@endpush
@section('content')
<div class="phone">
<header class="cashHeader"><button type="button" class="tool" data-open="menu-mvl" aria-label="Menu" title="Menu">@include('ui.icon', ['name' => 'Menu'])</button><a href="{{ route('mvl.index') }}">{{ auth()->user()->establishment->name }}</a><small>{{ auth()->user()->name }}</small></header>
<main id="conteudo">
<div class="heading"><div><h1 id="page-title">@yield('heading')</h1><p data-mvl-status role="status" aria-live="polite">Ligado ao servidor.</p></div>@hasSection('back')<div class="headActions"><a class="btn basic" href="@yield('back')">@include('ui.icon', ['name' => 'ArrowLeft'])Mesas</a></div>@endif</div>
@include('ui.messages')
<div class="notice wait d-none" data-mvl-pending role="alert"><div><strong>Envio por confirmar.</strong> <span data-mvl-pending-text>Sem ligação ao servidor: não sabemos se a operação foi registada.</span>
<button type="button" class="btn mainBtn w-100 mt-2" data-mvl-retry>Repetir o mesmo envio</button>
<span class="small d-block mt-2">Repetir não duplica: o servidor reconhece a mesma tentativa.</span></div></div>
<div class="notice bad d-none" data-mvl-error role="alert"></div>
@yield('mvl-content')
</main>
</div>
<x-drawer id="menu-mvl" title="MVL · Equipa" side="left"><nav class="kMenu" aria-label="Menu">
<a class="btn {{ request()->routeIs('mvl.index') ? 'on' : '' }}" href="{{ route('mvl.index') }}">@include('ui.icon', ['name' => 'Grid2X2'])Mesas</a>
<a class="btn {{ request()->routeIs('mvl.diagnostics') ? 'on' : '' }}" href="{{ route('mvl.diagnostics') }}">@include('ui.icon', ['name' => 'Smartphone'])Diagnóstico da ligação</a>
<a class="btn" href="{{ route('home') }}">@include('ui.icon', ['name' => 'LayoutDashboard'])Início</a>
<form method="post" action="{{ route('logout') }}" data-logout>@csrf<button class="btn">@include('ui.icon', ['name' => 'LogOut'])Sair</button></form>
<p class="above">Pagamentos e vendas são feitos só no caixa. Aqui pede-se a conta e acompanha-se a cozinha.</p></nav></x-drawer>
@endsection
