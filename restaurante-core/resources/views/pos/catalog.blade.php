@extends('layouts.backoffice')
@section('title', 'Produtos · Sistema de Restaurante')
@section('stage')
<div class="crumb"><div><a href="{{ route('pos.catalog') }}">Produtos</a><span>/</span>Listagem</div><section>
    @can('catalog.manage')<button type="button" class="btn mainBtn" data-open="novo-produto">@include('ui.icon', ['name' => 'Plus'])Adicionar Produto</button>@endcan
    <button type="button" class="btn basic" data-open="mais-produtos">@include('ui.icon', ['name' => 'ChevronDown'])Mais</button>
</section></div>
<form class="filterBox" method="get" action="{{ route('pos.catalog') }}">
    <div class="rowOne">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120" placeholder="Pesquisa por Nome ou Referência" aria-label="Pesquisa por Nome ou Referência">
        <select class="form-select" name="category" aria-label="Categoria"><option value="">Categorias</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((int) ($filters['category'] ?? 0) === $category->id)>{{ $category->name }}</option>@endforeach</select>
        <select class="form-select" name="state" aria-label="Estado"><option value="">Estado</option><option value="on" @selected(($filters['state'] ?? '') === 'on')>Habilitado no POS</option><option value="off" @selected(($filters['state'] ?? '') === 'off')>Indisponível</option></select>
        <select class="form-select" name="unit" aria-label="Tipo"><option value="">Tipo</option>@foreach(['un' => 'Unidade', 'kg' => 'Ao peso (kg)', 'L' => 'Litro'] as $value => $label)<option value="{{ $value }}" @selected(($filters['unit'] ?? '') === $value)>{{ $label }}</option>@endforeach</select>
    </div>
    <div class="rowThree">
        @foreach([1 => 'Referência', 2 => 'Nome do Produto', 3 => 'Preço', 4 => 'Unidade', 5 => 'Stock', 6 => 'Estado'] as $column => $label)<label><input type="checkbox" data-column="{{ $column }}" checked> {{ $label }}</label>@endforeach
        <div><a class="btn linkBtn" href="{{ route('pos.catalog') }}">@include('ui.icon', ['name' => 'X'])Limpar</a><button class="btn basic">@include('ui.icon', ['name' => 'Search'])Pesquisar</button></div>
    </div>
</form>
<section class="plainList">
    @if($products->isEmpty())
    <div class="plainState">@include('ui.art', ['name' => 'box'])<h2>{{ array_filter($filters) ? 'Nenhum produto encontrado' : 'Não existem registos' }}</h2><p>{{ array_filter($filters) ? 'Altere a pesquisa ou limpe os filtros.' : 'Sem produtos. Crie uma categoria e adicione o primeiro produto.' }}</p></div>
    @else
    <div class="tableBox"><table class="table gridTable productsTable" data-columns><thead><tr><th scope="col">Ref</th><th scope="col">Nome</th><th scope="col">Preço</th><th scope="col">Unidade</th><th scope="col">Stock</th><th scope="col">Estado</th><th scope="col"><span class="visually-hidden">Ações</span></th></tr></thead><tbody>
    @foreach($products as $product)<tr><td><a href="{{ route('pos.catalog.edit',$product) }}">{{ $product->code }}</a></td><td><a href="{{ route('pos.catalog.edit',$product) }}">{{ $product->name }}</a><small>{{ $product->category->name }}</small></td><td>{{ $prices[$product->id] ? \App\Support\Money::unitDisplay($prices[$product->id]->unit_price).' MZN' : 'Por definir' }}</td><td>{{ $product->base_unit }}</td><td>{{ $product->stock_tracked ? 'Controlado' : '—' }}</td><td>{{ $product->active && $product->pos_enabled ? 'Habilitado no POS' : 'Indisponível' }}</td><td><a class="btn tiny" href="{{ route('pos.catalog.edit',$product) }}">@include('ui.icon', ['name' => 'ChevronRight'])Opções</a></td></tr>@endforeach
    </tbody></table></div>{{ $products->links() }}
    @endif
</section>
<p class="footNote">Produtos partilhados com o núcleo. Só aparecem no balcão quando estão ativos, habilitados para POS e com preço em vigor.</p>

<x-drawer id="mais-produtos" title="Produtos"><div class="kMenu">
    @can('catalog.manage')<button type="button" class="btn" data-open="nova-categoria">@include('ui.icon', ['name' => 'Layers'])Nova categoria</button>
    @if($categories->isNotEmpty())<button type="button" class="btn" data-open="postos">@include('ui.icon', ['name' => 'Printer'])Cozinha ou snack bar</button>@endif @endcan
    @can('payments.reconcile')<button type="button" class="btn" data-open="contas-recebedoras">@include('ui.icon', ['name' => 'CreditCard'])Contas recebedoras digitais</button>@endcan
    @can('stock.read')<a class="btn" href="{{ route('erp.stock') }}">@include('ui.icon', ['name' => 'Boxes'])Análise de stock</a>@endcan
</div><dl class="details above">@foreach($categories as $category)<div><dt>{{ $category->code }} · {{ $category->name }}</dt><dd>{{ \App\Models\Category::STATIONS[$category->station] }}</dd></div>@endforeach</dl></x-drawer>
@can('catalog.manage')
<x-drawer id="novo-produto" title="Novo produto"><form class="editForm" method="post" action="{{ route('pos.catalog.save','product') }}">@include('pos.key')
    @include('pos.product-fields',['product'=>null])
    <button class="btn mainBtn">Criar produto</button><p>Depois de criar, abra o produto para definir o preço com o acesso competente.</p></form></x-drawer>
<x-drawer id="nova-categoria" title="Nova categoria"><form class="editForm" method="post" action="{{ route('pos.catalog.save','category') }}">@include('pos.key')
    <label for="category-code">Código<input class="form-control" id="category-code" name="code" maxlength="40" required></label>
    <label for="category-name">Nome<input class="form-control" id="category-name" name="name" maxlength="120" required></label>
    <label for="category-station">Onde se prepara<select class="form-select" id="category-station" name="station">@foreach(\App\Models\Category::STATIONS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
    <label for="category-password">A sua palavra-passe<input class="form-control" type="password" id="category-password" name="current_password" autocomplete="current-password" required></label>
    <button class="btn mainBtn">Criar categoria</button></form></x-drawer>
<x-drawer id="postos" title="Cozinha ou snack bar"><form class="editForm" method="post" action="{{ route('pos.catalog.save','stations') }}">@include('pos.key')
    <p>Diga onde se prepara cada categoria. Cada parte do pedido sai na impressora desse posto. Os pedidos já enviados não mudam.</p>
    @foreach($categories as $category)<label for="station-{{ $category->id }}">{{ $category->name }}<select class="form-select" id="station-{{ $category->id }}" name="stations[{{ $category->id }}]">@foreach(\App\Models\Category::STATIONS as $value => $label)<option value="{{ $value }}" @selected($category->station === $value)>{{ $label }}</option>@endforeach</select></label>
    @endforeach
    <label for="stations-password">A sua palavra-passe<input class="form-control" type="password" id="stations-password" name="current_password" autocomplete="current-password" required></label>
    <button class="btn mainBtn">Guardar</button></form></x-drawer>
@endcan
@can('payments.reconcile')
<x-drawer id="contas-recebedoras" title="Contas recebedoras digitais">
    <dl class="details">@foreach($accounts as $account)<div><dt>{{ $account->code }} · {{ __('pos.'.$account->method) }}</dt><dd>{{ $account->name }}</dd></div>@endforeach</dl>
    <form class="editForm above" method="post" action="{{ route('pos.catalog.save','account') }}">@include('pos.key')
    <p>Use um único código por conta real. Não duplique a mesma conta: a referência é controlada dentro da conta recebedora. Não guarde credenciais nem números completos de cartão.</p>
    <div class="pair"><label for="account-code">Código único da conta<input class="form-control" id="account-code" name="code" maxlength="40" required></label>
    <label for="account-method">Meio<select class="form-select" id="account-method" name="method"><option value="mpesa">M-Pesa</option><option value="emola">e-Mola</option><option value="card">Cartão</option></select></label></div>
    <label for="account-name">Nome identificável<input class="form-control" id="account-name" name="name" maxlength="120" required></label>
    <label for="account-password">A sua palavra-passe<input class="form-control" type="password" id="account-password" name="current_password" autocomplete="current-password" required></label>
    <button class="btn mainBtn">Criar conta recebedora</button></form></x-drawer>
@endcan
@endsection
