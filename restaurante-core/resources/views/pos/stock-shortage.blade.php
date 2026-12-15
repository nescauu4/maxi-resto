@if(\App\Actions\Erp\Consumption::active(auth()->user()))
@include('erp.optional-approval', ['prefix' => $prefix, 'summary' => 'Falta de stock? Autorização do gerente', 'help' => 'Os produtos em stock saem agora e os pratos com receita consomem os ingredientes. Se o sistema indicar falta de stock, o gerente pode autorizar: a diferença fica como falta com custo provisório, para regularizar no ERP.', 'reasonLabel' => 'Motivo da falta'])
@endif
