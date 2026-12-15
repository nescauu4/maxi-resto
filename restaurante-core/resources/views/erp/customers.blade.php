@extends('erp.layout')
@section('heading','Clientes')
@section('description','Clientes identificados para cotações e encomendas. Registar um cliente não lhe dá crédito: só o gerente o autoriza.')
@section('erp-content')
<div class="table-responsive list-panel mb-4"><table class="table align-middle mb-0"><thead><tr><th>Código</th><th>Nome</th><th>Tipo</th><th>Contacto</th><th>Crédito</th><th></th></tr></thead><tbody>
@forelse($customers as $c)<tr><td class="fw-semibold">{{ $c->code }}</td><td>{{ $c->name }}@unless($c->active)<br><small class="text-secondary">Inativo</small>@endunless</td><td>{{ \App\Models\Customer::KINDS[$c->kind] }}</td><td>{{ $c->contact ?? '—' }}</td>
<td>{{ $c->creditEnabled() ? 'Até '.\App\Support\Money::display($c->credit_limit_cents).' · '.$c->credit_days.' dias' : 'Sem crédito' }}</td><td class="text-end"><a class="btn btn-outline-dark btn-sm" href="{{ route('erp.customers.show',$c->id) }}">Abrir</a></td></tr>
@empty<tr><td colspan="6" class="text-center text-secondary py-5">Ainda não há clientes.</td></tr>@endforelse
</tbody></table></div>{{ $customers->links() }}
@can('customers.manage')<section class="workspace-card"><h2 class="h5">Novo cliente</h2>
<form method="post" action="{{ route('erp.command','customer') }}">@include('pos.key')@include('erp.customer-fields',['customer'=>null])<button class="btn btn-dark mt-3">Guardar cliente</button></form></section>@endcan
@endsection
