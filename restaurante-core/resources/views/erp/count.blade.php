@extends('erp.layout')
@section('heading','Contagem n.º '.$count->id)
@section('description',$count->location->name.' · '.($count->product?->name ?? 'todos os produtos').' · corte '.$count->cutoff_at->format('d/m/Y H:i'))
@section('actions')<span class="status-pill {{ $count->state==='approved'?'status-active':'' }}">{{ \App\Models\StockCount::STATES[$count->state] }}</span>@endsection
@php($q = fn ($v) => \App\Support\Money::quantityDisplay($v))
@section('erp-content')
@if($count->recounts)<p class="small text-secondary">Recontagens pedidas: {{ $count->recounts }}.</p>@endif
@if($count->resolution_reason)<p class="small">Última decisão: {{ $count->resolution_reason }}</p>@endif
@if($count->state==='counting')
@can('stock.count')
<form method="post" action="{{ route('erp.command','count-submit') }}" class="workspace-card">@include('pos.key',['version'=>$count->version])<input type="hidden" name="id" value="{{ $count->id }}">
<p class="small text-secondary">Conte fisicamente cada lote e indique a quantidade encontrada (0 se não existir). As quantidades esperadas não são mostradas.</p>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Produto</th><th>Lote</th><th style="width:220px">Quantidade contada</th></tr></thead><tbody>
@foreach($count->lines as $line)<tr><td>{{ $line->product->name }}</td><td class="small">{{ $line->lot->label() }}</td>
<td><div class="input-group"><input class="form-control" name="counted[{{ $line->id }}]" inputmode="decimal" aria-label="Contado de {{ $line->product->name }} {{ $line->lot->label() }}" value="{{ old('counted.'.$line->id) }}" required><span class="input-group-text">{{ $line->product->base_unit }}</span></div></td></tr>@endforeach
</tbody></table></div><button class="btn btn-dark">Submeter contagem</button></form>
@else<p>Em contagem pela equipa de stock.</p>@endcan
@elseif($reveal)
<div class="table-responsive list-panel mb-4"><table class="table align-middle mb-0"><thead><tr><th>Produto</th><th>Lote</th><th class="text-end">Esperado no corte</th><th class="text-end">Contado</th><th class="text-end">Diferença</th><th class="text-end">Valor da diferença</th></tr></thead><tbody>
@foreach($count->lines as $line)@php($diff = \Brick\Math\BigDecimal::of($line->counted)->minus($line->expected))<tr><td>{{ $line->product->name }}</td><td class="small">{{ $line->lot->label() }}</td>
<td class="text-end">{{ $q($line->expected) }}</td><td class="text-end">{{ $q($line->counted) }}</td><td class="text-end {{ $diff->isNegative()?'text-danger':'' }}">{{ $q((string) $diff) }} {{ $line->product->base_unit }}</td>
<td class="text-end">{{ $line->lot->unit_cost !== null ? \App\Support\Money::display(($diff->isNegative() ? -1 : 1) * \App\Support\Money::line((string) $diff->abs(), $line->lot->unit_cost)) : 'Provisório' }}</td></tr>@endforeach
</tbody></table></div>
@if($count->state==='submitted')@can('stock.adjust.approve')
<form method="post" action="{{ route('erp.command','count-resolve') }}" class="workspace-card">@include('pos.key',['version'=>$count->version])<input type="hidden" name="id" value="{{ $count->id }}">
<h2 class="h5">Decisão do gerente</h2><div class="row g-3"><div class="col-md-6"><label class="form-label" for="decision">Decisão</label><select class="form-select" id="decision" name="decision"><option value="approve">Aprovar e ajustar as diferenças</option><option value="recount">Pedir recontagem</option><option value="cancel">Cancelar sem alterar o stock</option></select></div>
<div class="col-md-6"><label class="form-label" for="count-reason">Motivo</label><input class="form-control" id="count-reason" name="reason" minlength="5" maxlength="500" required></div>
@include('erp.password',['prefix'=>'count'])</div><button class="btn btn-dark mt-3">Confirmar decisão</button></form>
@endcan @endif
@else
<p class="text-secondary">{{ $count->state==='submitted' ? 'Contagem submetida. Aguarda a decisão do gerente.' : 'Contagem encerrada.' }}</p>
@endif
@if($count->state==='counting')@can('stock.adjust.approve')
<form method="post" action="{{ route('erp.command','count-resolve') }}" class="workspace-card mt-3">@include('pos.key',['version'=>$count->version])<input type="hidden" name="id" value="{{ $count->id }}"><input type="hidden" name="decision" value="cancel">
<div class="row g-3"><div class="col-md-6"><label class="form-label" for="cancel-reason">Motivo do cancelamento</label><input class="form-control" id="cancel-reason" name="reason" minlength="5" maxlength="500" required></div>@include('erp.password',['prefix'=>'cancel'])</div>
<button class="btn btn-outline-danger mt-3">Cancelar contagem sem alterar o stock</button></form>@endcan @endif
@endsection
