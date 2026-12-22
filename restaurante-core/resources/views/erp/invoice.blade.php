@extends('erp.layout')
@section('heading', $invoice->title())
@section('description', 'Cópia para consulta, arquivo ou envio ao cliente. Para guardar em PDF, escolha «Guardar como PDF» na janela de impressão.')
@section('actions')
<a class="btn basic" href="{{ route('erp.invoices', ['mes' => $invoice->issued_at->timezone('Africa/Maputo')->format('Y-m')]) }}">@include('ui.icon', ['name' => 'ArrowLeft'])Voltar</a>
<button type="button" class="btn mainBtn" data-print-now>@include('ui.icon', ['name' => 'Printer'])Imprimir ou guardar em PDF</button>
@endsection
@section('erp-content')
@if($invoice->credits->isNotEmpty())<div class="notice wait mb-3 d-print-none" role="status">@include('ui.icon', ['name' => 'CircleAlert'])<div>{{ $invoice->outstanding() === 0 ? 'Anulada' : 'Corrigida em parte' }} por @foreach($invoice->credits as $credit)<a href="{{ route('erp.invoices.show', $credit) }}">{{ $credit->reference }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach</div></div>@endif
@include('print.invoice-a4', ['copy' => 'Cópia'])
@endsection
