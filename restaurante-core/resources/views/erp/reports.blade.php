@extends('erp.layout')
@section('heading','Relatórios')
@section('description','Indicadores de gestão do período, cada um com a fórmula, a data de referência e o que fica de fora. Não é contabilidade nem declaração fiscal.')
@section('erp-content')
@php
    $m = fn ($c) => \App\Support\Money::display((int) $c);
    $cell = function ($value, string $type) use ($m) {
        if ($value === null) { return '—'; }
        return match ($type) {
            'money' => $m($value),
            'quantity' => \App\Support\Money::quantityDisplay((string) $value),
            'percent' => str_replace('.', ',', (string) $value).' %',
            'date' => \Carbon\Carbon::parse($value)->format('d/m/Y'),
            'datetime' => \Carbon\Carbon::parse($value)->format('d/m/Y H:i'),
            default => (string) $value,
        };
    };
    $badges = ['Provisório' => 'text-bg-warning', 'Indisponível' => 'text-bg-secondary', 'Vencido (bloqueado)' => 'text-bg-danger', 'Vence hoje' => 'text-bg-warning'];
@endphp
<nav class="nav nav-pills gap-1 mb-3" aria-label="Relatórios">
@foreach(\App\Actions\Erp\Reports::REPORTS as $key => $label)
<a class="nav-link {{ $report === $key ? 'active' : '' }}" @if($report === $key) aria-current="page" @endif href="{{ route('erp.reports', ['relatorio' => $key, 'de' => $from->toDateString(), 'ate' => $to->toDateString()]) }}">{{ $label }}</a>
@endforeach
</nav>
<form class="filter-bar d-flex flex-wrap gap-2 align-items-end mb-3" method="get" action="{{ route('erp.reports') }}">
<input type="hidden" name="relatorio" value="{{ $report }}">
<div><label class="form-label small mb-1" for="p-from">De</label><input class="form-control form-control-sm" type="date" id="p-from" name="de" value="{{ $from->toDateString() }}"></div>
<div><label class="form-label small mb-1" for="p-to">Até (inclusive)</label><input class="form-control form-control-sm" type="date" id="p-to" name="ate" value="{{ $to->toDateString() }}"></div>
<button class="btn btn-outline-dark btn-sm">Ver período</button><span class="small text-secondary">Dias inteiros na hora de Maputo; até {{ \App\Http\Controllers\Erp\ReportController::MAX_DAYS }} dias.</span>
@error('de')<div class="text-danger small w-100">{{ $message }}</div>@enderror
@error('ate')<div class="text-danger small w-100">{{ $message }}</div>@enderror</form>
@foreach($tables as $table)
<section class="workspace-card mb-4" aria-labelledby="t-{{ $loop->index }}">
<div class="d-flex justify-content-between align-items-start gap-2 flex-wrap mb-2">
<h2 class="h5 mb-0" id="t-{{ $loop->index }}">{{ $table['title'] }}</h2>
@can('reports.export')
<form method="post" action="{{ route('erp.reports.export') }}">@csrf
<input type="hidden" name="tabela" value="{{ $table['key'] }}"><input type="hidden" name="de" value="{{ $from->toDateString() }}"><input type="hidden" name="ate" value="{{ $to->toDateString() }}">
<button class="btn btn-outline-dark btn-sm">Exportar CSV</button></form>
@endcan
</div>
<div class="row g-2 mb-3">
@foreach($table['summary'] as $item)
<div class="col-md-4"><div class="metric-card"><span>{{ $item['label'] }}</span><strong>{{ is_int($item['value']) ? $m($item['value']) : $item['value'] }}</strong>@isset($item['note'])<small>{{ $item['note'] }}</small>@endisset</div></div>
@endforeach
</div>
<details class="small text-secondary mb-3"><summary>Como se calcula</summary><dl class="mt-2 mb-0">
<dt>Fórmula</dt><dd>{{ $table['formula'] }}</dd><dt>Data de referência</dt><dd>{{ $table['reference'] }}</dd><dt>Fica de fora</dt><dd class="mb-0">{{ $table['excludes'] }}</dd></dl></details>
@if($table['rows'] === [])
<p class="text-secondary mb-0">Sem registos neste período.</p>
@else
<div class="table-responsive list-panel"><table class="table table-sm align-middle mb-0"><thead><tr>
@foreach($table['columns'] as $column)<th @class(['text-end' => in_array($column['type'], ['money', 'quantity', 'percent'], true)]) @if($loop->first && $column['type'] === 'text') style="min-width: 12rem" @endif>{{ $column['label'] }}</th>@endforeach
</tr></thead><tbody>
@foreach($table['rows'] as $row)<tr>
@foreach($row as $i => $value)
@php($type = $table['columns'][$i]['type'])
<td @class(['text-end text-nowrap' => in_array($type, ['money', 'quantity', 'percent'], true), 'text-danger' => $type === 'money' && is_int($value) && $value < 0])>
@if(is_string($value) && isset($badges[$value]))<span class="badge {{ $badges[$value] }}">{{ $value }}</span>@else{{ $cell($value, $type) }}@endif</td>
@endforeach
</tr>@endforeach
</tbody></table></div>
@endif
</section>
@endforeach
@cannot('reports.export')<p class="small text-secondary">A exportação exige a permissão «Exportar relatórios».</p>@endcannot
@endsection
