@extends('erp.layout')
@section('heading','Nova compra')
@section('description','Fica em rascunho até ser submetida para aprovação.')
@section('erp-content')
<form method="post" action="{{ route('erp.command','purchase-save') }}" class="workspace-card">@include('pos.key')
@include('erp.purchase-fields')
<button class="btn btn-dark">Guardar rascunho</button></form>
@endsection
