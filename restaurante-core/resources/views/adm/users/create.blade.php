@extends('adm.layout')
@section('heading','Criar utilizador')
@section('description','O acesso inicial é temporário. A pessoa define a sua própria palavra-passe.')
@section('actions')<a class="btn btn-outline-secondary" href="{{ route('adm.users.index') }}">Voltar à equipa</a>@endsection
@section('adm-content')
<form method="post" action="{{ route('adm.users.store') }}" class="workspace-card">
    @csrf
    <div class="row g-3"><div class="col-md-6"><label for="name" class="form-label">Nome</label><input id="name" class="form-control" name="name" value="{{ old('name') }}" maxlength="160" required></div><div class="col-md-6"><label for="username" class="form-label">Utilizador</label><input id="username" class="form-control" name="username" value="{{ old('username') }}" pattern="[a-zA-Z0-9._-]{3,80}" maxlength="80" autocomplete="off" required><div class="form-text">Letras, números, ponto, hífen ou sublinhado.</div></div></div>
    @can('identity.permissions.manage')
    <fieldset class="mt-4"><legend class="h6">Perfis iniciais</legend><div class="row g-2">@foreach($roles as $role)<div class="col-md-4"><label class="form-check"><input class="form-check-input" type="checkbox" name="roles[]" value="{{ $role->code }}" @checked(in_array($role->code,old('roles',[])))><span class="form-check-label">{{ $role->name }}</span></label></div>@endforeach</div><p class="form-text">Pode acumular perfis. Administrador não inclui automaticamente os poderes de gerente.</p></fieldset>
    @endcan
    @include('adm.partials.confirm',['formId'=>'create','consequence'=>'Será criado um acesso temporário, apresentado uma única vez para entrega ao funcionário.'])
    <button class="btn btn-dark mt-3">Criar conta e emitir acesso</button>
</form>
@endsection

