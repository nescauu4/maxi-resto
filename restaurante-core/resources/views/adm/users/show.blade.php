@extends('adm.layout')
@section('heading',$user->name)
@section('description','Conta individual e direitos efetivos de acesso.')
@section('actions')<a class="btn btn-outline-secondary" href="{{ route('adm.users.index') }}">Voltar à equipa</a>@endsection
@section('adm-content')
<div class="d-flex gap-3 align-items-center mb-4"><span class="status-pill {{ $user->active?'status-active':'' }}">{{ $user->active?'Ativo':'Inativo' }}</span><span class="text-secondary small">{{ $sessions }} sessão(ões) recente(s)</span>@if($user->must_change_password)<span class="small">Troca de palavra-passe obrigatória</span>@endif</div>
<form method="post" action="{{ route('adm.users.update',$user) }}" class="workspace-card mb-4">
    @csrf @method('PUT')<input type="hidden" name="version" value="{{ old('version',$user->access_version) }}">
    <h2 class="h5 mb-3">Dados da conta</h2>
    <div class="row g-3"><div class="col-md-6"><label for="name" class="form-label">Nome</label><input id="name" class="form-control" name="name" value="{{ old('name',$user->name) }}" maxlength="160" required></div><div class="col-md-6"><label for="username" class="form-label">Utilizador</label><input id="username" class="form-control" name="username" value="{{ old('username',$user->username) }}" maxlength="80" pattern="[a-zA-Z0-9._-]{3,80}" required></div></div>
    @include('adm.partials.confirm',['formId'=>'details','consequence'=>'Guardar revoga as sessões anteriores desta conta. O histórico de operações é preservado.'])
    <button class="btn btn-dark mt-3">Guardar dados</button>
</form>
<form method="post" action="{{ route('adm.users.permissions',$user) }}" class="workspace-card mb-4">
    @csrf @method('PUT')<input type="hidden" name="version" value="{{ old('version',$user->access_version) }}">
    @php($canEdit=auth()->user()->can('identity.permissions.manage') && auth()->id()!==$user->id)
    <h2 class="h5">Perfis e permissões</h2>
    <p class="text-secondary small">Uma restrição individual prevalece sobre qualquer concessão. Sem concessão, o acesso é recusado.</p>
    <fieldset @disabled(!$canEdit)><legend class="h6">Perfis atribuídos</legend><div class="row g-2 mb-4">
    @foreach($roles as $role)<div class="col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="roles[]" value="{{ $role->code }}" @checked(in_array($role->id,$assigned))><span class="form-check-label">{{ $role->name }}</span></label></div>@endforeach
    </div></fieldset>
    <details><summary class="fw-semibold mb-3">Ver direitos efetivos e exceções individuais</summary>
    <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Permissão</th><th>Origem nos perfis</th><th>Exceção</th><th>Acesso atual</th></tr></thead><tbody>
    @foreach($effective as $permission)<tr><td>{{ $permission['label'] }}</td><td class="small">{{ implode(', ',$permission['roles']) ?: 'Sem concessão' }}</td><td>
    <select class="form-select form-select-sm permission-select" name="permissions[{{ $permission['code'] }}]" aria-label="Exceção para {{ $permission['label'] }}" @disabled(!$canEdit)>
    <option value="inherit" @selected(!$permission['effect'])>Usar perfis</option><option value="allow" @selected($permission['effect']==='allow')>Conceder</option><option value="deny" @selected($permission['effect']==='deny')>Negar</option></select></td>
    <td><span class="status-pill {{ $permission['allowed']?'status-active':'' }}">{{ $permission['allowed']?'Permitido':'Recusado' }}</span></td></tr>@endforeach
    </tbody></table></div><p class="form-text">O acesso atual reflete os dados guardados. Alterações nos campos só produzem efeito depois de guardar.</p></details>
    @if($canEdit)
    @include('adm.partials.confirm',['formId'=>'permissions','consequence'=>'As permissões mudam imediatamente e as sessões anteriores serão revogadas.'])
    <button class="btn btn-dark mt-3">Guardar acessos</button>
    @else<p class="small text-secondary mt-3 mb-0">Os seus próprios direitos só podem ser alterados por outro administrador autorizado.</p>@endif
</form>
<div class="row g-4"><div class="col-lg-6"><form method="post" action="{{ route('adm.users.active',$user) }}" class="workspace-card h-100">
    @csrf @method('PUT')<input type="hidden" name="version" value="{{ old('version',$user->access_version) }}"><input type="hidden" name="active" value="{{ $user->active?0:1 }}">
    <h2 class="h5">{{ $user->active?'Desativar conta':'Reativar conta' }}</h2><p class="small text-secondary">O histórico será preservado. Não é possível desativar o último administrador.</p>
    @include('adm.partials.confirm',['formId'=>'active','consequence'=>'Esta ação revoga as sessões da conta.'])
    <button class="btn btn-outline-danger mt-3">{{ $user->active?'Desativar conta':'Reativar conta' }}</button>
</form></div>
@if($user->active)<div class="col-lg-6"><form method="post" action="{{ route('adm.users.recover',$user) }}" class="workspace-card h-100">
    @csrf<input type="hidden" name="version" value="{{ old('version',$user->access_version) }}">
    <h2 class="h5">Recuperar acesso</h2><p class="small text-secondary">Emite um segredo de uso único, válido durante 30 minutos.</p>
    @include('adm.partials.confirm',['formId'=>'recovery','consequence'=>'A palavra-passe anterior deixa de funcionar e todas as sessões são revogadas.'])
    <button class="btn btn-outline-dark mt-3">Revogar acesso e emitir segredo</button>
</form></div>@endif</div>
@endsection

