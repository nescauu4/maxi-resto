@extends('adm.layout')
@section('heading','Configurações')
@section('description','Dados de apresentação do estabelecimento.')
@section('adm-content')
<form method="post" action="{{ route('adm.settings.update') }}" class="panel pad">
    @csrf @method('PUT')<input type="hidden" name="version" value="{{ old('version',$establishment->version) }}">
    <div class="row g-3">
        <div class="col-md-6"><label for="name" class="form-label">Nome de apresentação</label><input class="form-control" id="name" name="name" value="{{ old('name',$establishment->name) }}" maxlength="160" required></div>
        <div class="col-md-6"><label for="legal_name" class="form-label">Nome legal (opcional)</label><input class="form-control" id="legal_name" name="legal_name" value="{{ old('legal_name',$establishment->legal_name) }}" maxlength="160"></div>
        <div class="col-md-6"><label for="contact" class="form-label">Contacto (opcional)</label><input class="form-control" id="contact" name="contact" value="{{ old('contact',$establishment->contact) }}" maxlength="120"></div>
        <div class="col-md-6"><label for="address" class="form-label">Morada (opcional)</label><input class="form-control" id="address" name="address" value="{{ old('address',$establishment->address) }}" maxlength="255"></div>
        <div class="col-md-6"><label for="currency" class="form-label">Moeda</label><select id="currency" name="currency" class="form-select"><option value="MZN">MZN — Metical</option></select></div>
        <div class="col-md-6"><label for="timezone" class="form-label">Fuso horário</label><select id="timezone" name="timezone" class="form-select"><option value="Africa/Maputo">Africa/Maputo</option></select></div>
    </div>
    <p class="text-secondary small mt-3">O NUIT, o IVA e as faturas configuram-se em <a href="{{ route('adm.invoicing') }}">Faturação</a>. As contas de M-Pesa, e-Mola e cartão, em Produtos.</p>
    @include('adm.partials.confirm',['formId'=>'settings'])
    <button class="btn mainBtn mt-3">Guardar configurações</button>
</form>
@endsection

