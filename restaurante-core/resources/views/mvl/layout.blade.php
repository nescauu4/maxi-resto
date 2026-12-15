@extends('layouts.app')
@section('title', 'MVL · Sistema de Restaurante')
@push('head')
<link rel="manifest" href="{{ route('pwa.manifest') }}"><meta name="theme-color" content="#20252a">
<link rel="apple-touch-icon" href="{{ asset('icons/equipa-192.png') }}"><meta name="pwa-scope" content="{{ route('mvl.index', absolute: false) }}" data-sw="{{ route('pwa.sw') }}">
@endpush
@section('content')
<div class="mvl-shell mx-auto">
<div class="d-flex align-items-center justify-content-between gap-2 mb-3">
<div><p class="eyebrow mb-1">MVL · Equipa</p><h1 class="h4 mb-0" id="page-title">@yield('heading')</h1></div>
@hasSection('back')<a class="btn btn-outline-dark" href="@yield('back')">Mesas</a>@endif
</div>
<p class="small mb-3" data-mvl-status role="status" aria-live="polite">Ligado ao servidor.</p>
<div class="alert alert-warning d-none" data-mvl-pending role="alert"><strong>Envio por confirmar.</strong> <span data-mvl-pending-text>Sem ligação ao servidor: não sabemos se a operação foi registada.</span>
<button type="button" class="btn btn-dark btn-sm mt-2 d-block" data-mvl-retry>Repetir o mesmo envio</button>
<span class="small d-block mt-1">Repetir não duplica: o servidor reconhece a mesma tentativa.</span></div>
<div class="alert alert-danger d-none" data-mvl-error role="alert"></div>
@yield('mvl-content')
</div>
@endsection
