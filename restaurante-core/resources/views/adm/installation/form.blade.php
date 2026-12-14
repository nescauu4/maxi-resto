@extends('adm.layout')
@php($singular=['halls'=>'salão','tables'=>'mesa','devices'=>'dispositivo','zones'=>'zona de entrega','locations'=>'local de stock'])
@section('heading',($record?'Editar ':'Criar ').$singular[$kind])
@section('description','Identificação única dentro do estabelecimento.')
@section('actions')<a class="btn btn-outline-secondary" href="{{ route('adm.installation.index',$kind) }}">Voltar à lista</a>@endsection
@section('adm-content')
<form method="post" action="{{ $record?route('adm.installation.update',['kind'=>$kind,'id'=>$record->id]):route('adm.installation.store',$kind) }}" class="workspace-card">
    @csrf @if($record)@method('PUT')<input type="hidden" name="version" value="{{ old('version',$record->version) }}">@endif
    <div class="row g-3">
        <div class="col-md-4"><label for="code" class="form-label">Código</label><input id="code" class="form-control" name="code" value="{{ old('code',$record?->code) }}" pattern="[a-zA-Z0-9_-]{1,40}" maxlength="40" required><div class="form-text">Ex.: {{ ['halls'=>'S01','tables'=>'M01','devices'=>'POS01','zones'=>'Z01','locations'=>'ARM01'][$kind] }}</div></div>
        <div class="col-md-8"><label for="name" class="form-label">Nome</label><input id="name" class="form-control" name="name" value="{{ old('name',$record?->name) }}" maxlength="120" required></div>
        @if($kind==='tables')
        <div class="col-md-6"><label for="hall_id" class="form-label">Salão</label><select id="hall_id" class="form-select" name="hall_id" required><option value="">Escolher salão</option>@foreach($halls as $hall)<option value="{{ $hall->id }}" @selected(old('hall_id',$record?->hall_id)==$hall->id)>{{ $hall->name }}{{ $hall->active?'':' (inativo)' }}</option>@endforeach</select></div>
        <div class="col-md-6"><label for="capacity" class="form-label">Lugares (opcional)</label><input id="capacity" type="number" min="1" max="1000" class="form-control" name="capacity" value="{{ old('capacity',$record?->capacity) }}"></div>
        @endif
        @if($kind==='zones')
        <div class="col-md-6"><label for="fee" class="form-label">Taxa de entrega (MZN)</label><input id="fee" class="form-control" name="fee" inputmode="decimal" value="{{ old('fee',$record?\App\Support\Money::input($record->fee_cents):'') }}" required><div class="form-text">Mostrada ao cliente e copiada para cada pedido. Mudar a taxa não altera pedidos já registados.</div></div>
        @endif
        @if($kind==='locations')
        <div class="col-md-6"><label for="kind" class="form-label">Tipo de local</label><select id="kind" class="form-select" name="kind">@foreach(\App\Models\StockLocation::KINDS as $code=>$name)<option value="{{ $code }}" @selected(old('kind',$record?->kind)===$code)>{{ $name }}</option>@endforeach</select><div class="form-text">Armazém, cozinha, bar e câmaras têm stock separado.</div></div>
        @endif
        @if($kind==='devices')
        <div class="col-md-6"><label for="kind" class="form-label">Tipo de dispositivo</label><select id="kind" class="form-select" name="kind">@foreach(['POS'=>'POS / caixa','KDS'=>'KDS / cozinha','TV'=>'TV','PRINT'=>'Impressora'] as $code=>$name)<option value="{{ $code }}" @selected(old('kind',$record?->kind)===$code)>{{ $name }}</option>@endforeach</select></div>
        @endif
        <div class="col-md-6"><label for="active" class="form-label">Estado</label><select class="form-select" name="active" id="active"><option value="1" @selected((string)old('active',$record?->active??($kind==='devices'?0:1))==='1')>Ativo</option><option value="0" @selected((string)old('active',$record?->active??($kind==='devices'?0:1))==='0')>Inativo</option></select>
        @if($kind==='devices')<div class="form-text">Um novo dispositivo fica inativo até emitir uma credencial.</div>@endif</div>
    </div>
    @include('adm.partials.confirm',['formId'=>'record'])
    <button class="btn btn-dark mt-3">Guardar registo</button>
</form>
@if($kind==='devices' && $record)
<section class="workspace-card mt-4">
    <h2 class="h5">Credencial do dispositivo</h2><p class="text-secondary">Estado: {{ $record->credential_issued_at?'emitida':'não emitida ou revogada' }}. O segredo nunca é apresentado novamente.</p>
    <form method="post" action="{{ route('adm.devices.credential',['id'=>$record->id,'operation'=>'issue']) }}">
        @csrf<input type="hidden" name="version" value="{{ old('version',$record->version) }}">
        @include('adm.partials.confirm',['formId'=>'issue','consequence'=>'Emite uma nova credencial, invalida a anterior e ativa o dispositivo. Entregue-a apenas ao equipamento correto.'])
        <button class="btn btn-outline-dark mt-3">{{ $record->credential_issued_at?'Substituir credencial':'Emitir credencial' }}</button>
    </form>
    @if($record->credential_issued_at)
    <details class="mt-4"><summary class="text-danger">Revogar credencial e desativar dispositivo</summary>
        <form method="post" action="{{ route('adm.devices.credential',['id'=>$record->id,'operation'=>'revoke']) }}">
        @csrf<input type="hidden" name="version" value="{{ old('version',$record->version) }}">
        @include('adm.partials.confirm',['formId'=>'revoke','consequence'=>'A credencial deixa de funcionar imediatamente e o dispositivo fica inativo.'])
        <button class="btn btn-outline-danger mt-3">Revogar credencial</button></form>
    </details>
    @endif
</section>
@endif
@endsection

