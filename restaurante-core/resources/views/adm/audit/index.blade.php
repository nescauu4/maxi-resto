@extends('adm.layout')
@section('heading','Auditoria')
@section('description','Consulte alterações e acessos, sem editar o histórico.')
@section('adm-content')
<form method="get" class="filter-bar row g-3 mb-4">
    <div class="col-md-3"><label class="form-label small" for="from">Desde</label><input type="date" class="form-control" name="from" id="from" value="{{ request('from') }}"></div>
    <div class="col-md-3"><label class="form-label small" for="to">Até</label><input type="date" class="form-control" name="to" id="to" value="{{ request('to') }}"></div>
    <div class="col-md-3"><label class="form-label small" for="actor">Responsável</label><select class="form-select" id="actor" name="actor"><option value="">Todos</option>@foreach($actors as $id=>$name)<option value="{{ $id }}" @selected(request('actor')==$id)>{{ $name }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label small" for="action">Ação</label><select class="form-select" id="action" name="action"><option value="">Todas</option>@foreach($actions as $action)<option value="{{ $action }}" @selected(request('action')===$action)>{{ __('audit.'.$action) }}</option>@endforeach</select></div>
    <div class="col-md-5"><label class="form-label small" for="target_type">Tipo de registo</label><select name="target_type" id="target_type" class="form-select"><option value="">Todos</option>@foreach(['user'=>'Utilizador','halls'=>'Salão','tables'=>'Mesa','devices'=>'Dispositivo','establishment'=>'Estabelecimento','category'=>'Categoria','product'=>'Produto','receiving_account'=>'Conta recebedora','cash_session'=>'Sessão de caixa','pos_order'=>'Pedido de balcão','sale'=>'Venda interna'] as $code=>$label)<option value="{{ $code }}" @selected(request('target_type')===$code)>{{ $label }}</option>@endforeach</select></div>
    <div class="col-md-4"><label class="form-label small" for="target_id">Número do registo</label><input type="number" min="1" class="form-control" id="target_id" name="target_id" value="{{ request('target_id') }}"></div>
    <div class="col-md-3 d-flex gap-2 align-items-end"><button class="btn btn-outline-dark">Filtrar</button><a href="{{ route('adm.audit.index') }}" class="btn btn-link text-secondary">Limpar</a></div>
</form>
<div class="list-panel table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Data</th><th>Responsável</th><th>Ação</th><th><span class="visually-hidden">Detalhes</span></th></tr></thead><tbody>
@forelse($events as $event)<tr><td class="small text-nowrap">{{ \Illuminate\Support\Carbon::parse($event->created_at,'UTC')->timezone('Africa/Maputo')->format('d/m/Y H:i:s') }}</td><td>{{ $actors[$event->actor_id]??'Manutenção local' }}</td><td>{{ __('audit.'.$event->action) }}</td><td><a class="btn btn-sm btn-outline-dark" href="{{ route('adm.audit.show',$event->id) }}">Ver detalhe</a></td></tr>
@empty<tr><td colspan="4" class="text-center text-secondary py-5">Não existem eventos para estes filtros.</td></tr>@endforelse
</tbody></table></div><div class="mt-3">{{ $events->links() }}</div>
@can('audit.export')
<details class="workspace-card mt-4"><summary class="fw-semibold">Exportar resultados em CSV</summary>
<form method="post" action="{{ route('adm.audit.export') }}">
    @csrf
    @foreach(request()->only(['from','to','actor','action','target_type','target_id']) as $field=>$value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach
    @include('adm.partials.confirm',['formId'=>'export','consequence'=>'Exporta até 10 000 eventos com os filtros atuais. A exportação também fica auditada.'])
    <button class="btn btn-outline-dark mt-3">Descarregar CSV</button>
</form></details>
@endcan
@endsection

