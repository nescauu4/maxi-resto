@extends('erp.layout')
@section('heading','Clientes')
@section('description','Clientes identificados para cotações e encomendas. Registar um cliente não lhe dá crédito: só o gerente o autoriza.')
@section('actions')
@can('customers.manage')<button type="button" class="btn mainBtn" data-open="novo-cliente">@include('ui.icon', ['name' => 'Plus'])Novo cliente</button>@endcan
@endsection
@section('erp-content')
<div class="panel tableBox mb-4"><div class="panelTop"><h2>Contas de clientes</h2></div><table class="table gridTable"><thead><tr><th>Código</th><th>Nome</th><th>Tipo</th><th>Contacto</th><th>Crédito</th><th></th></tr></thead><tbody>
@forelse($customers as $c)<tr><td class="fw-semibold"><a class="rowLink" href="{{ route('erp.customers.show',$c->id) }}">{{ $c->code }}</a></td><td>{{ $c->name }}@unless($c->active)<br><small class="text-secondary">Inativo</small>@endunless</td><td>{{ \App\Models\Customer::KINDS[$c->kind] }}</td><td>{{ $c->contact ?? '—' }}</td>
<td>{{ $c->creditEnabled() ? 'Até '.\App\Support\Money::display($c->credit_limit_cents).' · '.$c->credit_days.' dias' : 'Sem crédito' }}</td><td class="text-end"><a class="rowGo" href="{{ route('erp.customers.show',$c->id) }}" aria-label="Abrir {{ $c->code }}">@include('ui.icon', ['name' => 'ChevronRight'])</a></td></tr>
@empty<tr><td colspan="6" class="text-center text-secondary py-5">Ainda não há clientes.</td></tr>@endforelse
</tbody></table></div>{{ $customers->links() }}
@can('customers.manage')<x-drawer id="novo-cliente" title="Novo cliente">
<form method="post" action="{{ route('erp.command','customer') }}">@include('pos.key')@include('erp.customer-fields',['customer'=>null])<button class="btn mainBtn mt-3">Guardar cliente</button></form></x-drawer>@endcan
@endsection
