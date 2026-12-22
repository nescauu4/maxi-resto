@extends('adm.layout')
@php($titles=['halls'=>'Salões','tables'=>'Mesas','devices'=>'Dispositivos','zones'=>'Zonas de entrega','locations'=>'Locais de stock'])
@section('heading',$titles[$kind])
@section('description', $kind==='devices'?'POS, KDS, TVs e impressoras identificados individualmente.':'Organize os espaços do restaurante sem apagar o histórico.')
@section('actions')<a class="btn mainBtn" href="{{ route('adm.installation.create',$kind) }}">@include('ui.icon', ['name' => 'Plus'])Criar registo</a>@endsection
@section('adm-content')
<form method="get" class="panel filters row g-2 mb-4"><div class="col-md-7"><label class="form-label small" for="q">Código ou nome</label><input name="q" id="q" class="form-control" value="{{ request('q') }}" maxlength="120"></div><div class="col-md-3"><label for="active" class="form-label small">Estado</label><select id="active" name="active" class="form-select"><option value="">Todos</option><option value="1" @selected(request('active')==='1')>Ativos</option><option value="0" @selected(request('active')==='0')>Inativos</option></select></div><div class="col-md-2 d-flex align-items-end"><button class="btn basic">Filtrar</button></div></form>
<div class="panel tableBox"><div class="panelTop"><h2>{{ $titles[$kind] }}</h2></div><table class="table gridTable"><thead><tr><th>Código</th><th>Nome</th>@if($kind==='tables')<th>Salão / lugares</th>@endif @if($kind==='devices')<th>Tipo</th><th>Credencial</th>@endif @if($kind==='zones')<th>Taxa</th>@endif @if($kind==='locations')<th>Tipo</th>@endif<th>Estado</th><th><span class="visually-hidden">Ações</span></th></tr></thead><tbody>
@forelse($records as $record)<tr><td class="fw-semibold">{{ $record->code }}</td><td>{{ $record->name }}</td>@if($kind==='tables')<td>{{ $record->hall->name }} · {{ $record->capacity??'—' }}</td>@endif
@if($kind==='zones')<td>{{ \App\Support\Money::display($record->fee_cents) }}</td>@endif
@if($kind==='locations')<td>{{ \App\Models\StockLocation::KINDS[$record->kind] }}</td>@endif
@if($kind==='devices')<td>{{ $record->kind }}</td><td>{{ $record->credential_issued_at?'Emitida':'Não emitida' }}</td>@endif
<td><span class="flag {{ $record->active ? 'good' : 'grey' }}">{{ $record->active?'Ativo':'Inativo' }}</span></td><td class="text-end"><a class="btn linkBtn tiny" href="{{ route('adm.installation.edit',['kind'=>$kind,'id'=>$record->id]) }}">@include('ui.icon', ['name' => 'ArrowRight'])Editar</a></td></tr>
@empty<tr><td colspan="7" class="text-center text-secondary py-5">Nenhum registo encontrado. Pode criar o primeiro acima.</td></tr>@endforelse
</tbody></table></div><div class="mt-3">{{ $records->links() }}</div>
@if($kind==='devices')<p class="small text-secondary mt-3">Ativo significa autorizado. Não indica que o equipamento esteja ligado: o sinal das TVs aparece em TVs e o das impressoras em Impressoras.</p>@endif
@endsection

