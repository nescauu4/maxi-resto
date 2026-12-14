@extends('pos.layout')
@section('heading','Catálogo do balcão')
@section('pos-content')
<p class="text-secondary">Produtos partilhados com o núcleo. Só aparecem no balcão quando estão ativos, habilitados para POS e com preço em vigor.</p>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Código / produto</th><th>Categoria</th><th>Unidade</th><th>Preço MZN</th><th>Estado</th><th></th></tr></thead><tbody>
@forelse($products as $product)<tr><td><span class="small text-secondary">{{ $product->code }}</span><br>{{ $product->name }}</td><td>{{ $product->category->name }}</td><td>{{ $product->base_unit }}</td><td>{{ $prices[$product->id]?->unit_price ?? 'Por definir' }}</td><td>{{ $product->active && $product->pos_enabled ? 'Habilitado no POS' : 'Indisponível' }}</td><td><a href="{{ route('pos.catalog.edit',$product) }}">Abrir</a></td></tr>@empty<tr><td colspan="6">Sem produtos. Crie uma categoria e adicione o primeiro produto.</td></tr>@endforelse</tbody></table></div>{{ $products->links() }}
<div class="row g-4 mt-3">
@can('catalog.manage')
<div class="col-lg-4"><section class="workspace-card"><h2 class="h5">Nova categoria</h2><form method="post" action="{{ route('pos.catalog.save','category') }}">@include('pos.key')
<label class="form-label" for="category-code">Código</label><input class="form-control mb-3" id="category-code" name="code" maxlength="40" required>
<label class="form-label" for="category-name">Nome</label><input class="form-control mb-3" id="category-name" name="name" maxlength="120" required>
<label class="form-label" for="category-password">A sua palavra-passe</label><input class="form-control" type="password" id="category-password" name="current_password" autocomplete="current-password" required>
<button class="btn btn-dark mt-3">Criar categoria</button></form></section></div>
<div class="col-lg-8"><section class="workspace-card"><h2 class="h5">Novo produto</h2><form method="post" action="{{ route('pos.catalog.save','product') }}">@include('pos.key')
@include('pos.product-fields',['product'=>null])
<button class="btn btn-dark mt-3">Criar produto</button><p class="small text-secondary mt-2 mb-0">Depois de criar, abra o produto para definir o preço com o acesso competente.</p></form></section></div>
@endcan
</div>
@can('payments.reconcile')
<section class="workspace-card mt-4"><h2 class="h5">Contas recebedoras digitais</h2><p class="small text-secondary">Use um único código por conta real. Não duplique a mesma conta: a referência é controlada dentro da conta recebedora. Não guarde credenciais nem números completos de cartão.</p>
@foreach($accounts as $account)<p class="small">{{ $account->code }} · {{ __('pos.'.$account->method) }} · {{ $account->name }}</p>@endforeach
<form method="post" action="{{ route('pos.catalog.save','account') }}">@include('pos.key')
<div class="row g-3"><div class="col-md-3"><label class="form-label" for="account-code">Código único da conta</label><input class="form-control" id="account-code" name="code" maxlength="40" required></div>
<div class="col-md-3"><label class="form-label" for="account-method">Meio</label><select class="form-select" id="account-method" name="method"><option value="mpesa">M-Pesa</option><option value="emola">e-Mola</option><option value="card">Cartão</option></select></div>
<div class="col-md-6"><label class="form-label" for="account-name">Nome identificável</label><input class="form-control" id="account-name" name="name" maxlength="120" required></div>
<div class="col-md-6"><label class="form-label" for="account-password">A sua palavra-passe</label><input class="form-control" type="password" id="account-password" name="current_password" autocomplete="current-password" required></div></div><button class="btn btn-dark mt-3">Criar conta recebedora</button></form>
</section>@endcan
@endsection

