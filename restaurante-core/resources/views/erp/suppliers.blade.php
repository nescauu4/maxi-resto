@extends('erp.layout')
@section('heading','Fornecedores')
@section('description','Desativar um fornecedor impede novas compras e mantém o histórico.')
@section('actions')
<button type="button" class="btn mainBtn" data-open="fornecedor">@include('ui.icon', ['name' => 'Plus']){{ $editing ? 'Editar fornecedor' : 'Novo fornecedor' }}</button>
@endsection
@section('erp-content')
<div class="panel tableBox mb-4"><div class="panelTop"><h2>Contactos de compra</h2></div><table class="table gridTable"><thead><tr><th>Código</th><th>Nome</th><th>Contacto</th><th>NUIT</th><th>Estado</th><th></th></tr></thead><tbody>
@forelse($suppliers as $s)<tr><td class="fw-semibold">{{ $s->code }}</td><td>{{ $s->name }}</td><td>{{ $s->contact ?? '—' }}</td><td>{{ $s->tax_id ?? '—' }}</td><td><span class="flag {{ $s->active ? 'good' : 'grey' }}">{{ $s->active?'Ativo':'Inativo' }}</span></td><td class="text-end"><a class="btn linkBtn tiny" href="{{ route('erp.suppliers',['edit'=>$s->id]) }}">@include('ui.icon', ['name' => 'ArrowRight'])Editar</a></td></tr>
@empty<tr><td colspan="6" class="text-center text-secondary py-5">Ainda não há fornecedores.</td></tr>@endforelse
</tbody></table></div>{{ $suppliers->links() }}
<x-drawer id="fornecedor" :title="$editing ? 'Editar '.$editing->name : 'Novo fornecedor'" :open="(bool) $editing">
<form method="post" action="{{ route('erp.command','supplier') }}">@include('pos.key',$editing ? ['version'=>$editing->version] : [])@if($editing)<input type="hidden" name="id" value="{{ $editing->id }}">@endif
<div class="row g-3"><div class="col-md-3"><label class="form-label" for="s-code">Código</label><input class="form-control" id="s-code" name="code" maxlength="40" value="{{ old('code',$editing?->code) }}" required></div>
<div class="col-md-5"><label class="form-label" for="s-name">Nome</label><input class="form-control" id="s-name" name="name" maxlength="160" value="{{ old('name',$editing?->name) }}" required></div>
<div class="col-md-4"><label class="form-label" for="s-contact">Contacto</label><input class="form-control" id="s-contact" name="contact" maxlength="120" value="{{ old('contact',$editing?->contact) }}"></div>
<div class="col-md-3"><label class="form-label" for="s-tax">NUIT (se aplicável)</label><input class="form-control" id="s-tax" name="tax_id" maxlength="40" value="{{ old('tax_id',$editing?->tax_id) }}"></div>
<div class="col-md-6"><label class="form-label" for="s-terms">Condições de pagamento</label><input class="form-control" id="s-terms" name="payment_terms" maxlength="200" value="{{ old('payment_terms',$editing?->payment_terms) }}"></div>
<div class="col-md-3"><label class="form-label" for="s-active">Estado</label><select class="form-select" id="s-active" name="active"><option value="1" @selected(old('active',$editing?->active ?? true))>Ativo</option><option value="0" @selected(! old('active',$editing?->active ?? true))>Inativo</option></select></div></div>
<button class="btn mainBtn mt-3">Guardar fornecedor</button>@if($editing) <a class="btn linkBtn mt-3" href="{{ route('erp.suppliers') }}">Novo em vez de editar</a>@endif</form></x-drawer>
@endsection
