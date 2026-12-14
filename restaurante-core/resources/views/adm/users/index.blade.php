@extends('adm.layout')
@section('heading','Equipa e acessos')
@section('description','Contas individuais, perfis e permissões da equipa.')
@section('actions')<a class="btn btn-dark" href="{{ route('adm.users.create') }}">Criar utilizador</a>@endsection
@section('adm-content')
<form class="filter-bar row g-2 mb-4" method="get">
    <div class="col-md-5"><label class="form-label small" for="q">Nome ou utilizador</label><input class="form-control" id="q" name="q" value="{{ request('q') }}" maxlength="80"></div>
    <div class="col-md-3"><label class="form-label small" for="active">Estado</label><select class="form-select" name="active" id="active"><option value="">Todos</option><option value="1" @selected(request('active')==='1')>Ativos</option><option value="0" @selected(request('active')==='0')>Inativos</option></select></div>
    <div class="col-md-3"><label class="form-label small" for="role">Perfil</label><select class="form-select" id="role" name="role"><option value="">Todos</option>@foreach($roles as $role)<option value="{{ $role->code }}" @selected(request('role')===$role->code)>{{ $role->name }}</option>@endforeach</select></div>
    <div class="col-md-1 d-flex align-items-end"><button class="btn btn-outline-dark">Filtrar</button></div>
</form>
<div class="table-responsive list-panel"><table class="table align-middle mb-0"><thead><tr><th>Nome</th><th>Utilizador</th><th>Perfis</th><th>Estado</th><th><span class="visually-hidden">Ações</span></th></tr></thead><tbody>
@forelse($users as $user)<tr><td class="fw-semibold">{{ $user->name }}</td><td>{{ $user->username }}</td><td class="small">{{ ($roleNames[$user->id]??collect())->pluck("name")->implode(", ") ?: "Sem perfis" }}</td><td><span class="status-pill {{ $user->active?'status-active':'' }}">{{ $user->active?'Ativo':'Inativo' }}</span></td><td class="text-end"><a href="{{ route('adm.users.show',$user) }}" class="btn btn-sm btn-outline-dark">Gerir acesso</a></td></tr>
@empty<tr><td colspan="5" class="text-center text-secondary py-5">Nenhum utilizador encontrado com estes filtros.</td></tr>@endforelse
</tbody></table></div><div class="mt-3">{{ $users->links() }}</div>
@endsection

