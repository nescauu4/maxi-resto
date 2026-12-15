@extends('erp.layout')
@section('heading','Receita · '.$product->name)
@section('description','Rendimento na unidade do produto ('.$product->base_unit.'); ingredientes na unidade base de cada um. Quantidade bruta = líquida ÷ (1 − perda).')
@section('actions')<a class="btn btn-outline-dark" href="{{ route('erp.recipes') }}">Todas as receitas</a>@endsection
@section('erp-content')
@php($draft = $versions->firstWhere('state','draft'))
@php($manage = auth()->user()->can('catalog.manage'))
<p class="small">@if($product->stock_tracked)<strong>Produto em stock:</strong> é vendido a partir do seu stock (sai na entrega ao cliente) e a receita é usada nas ordens de produção.@else<strong>Consumo na preparação:</strong> cada pedido confirmado na cozinha desconta os ingredientes em {{ $product->stockLocation?->name ?? '— defina o local no catálogo —' }}.@endif</p>
@forelse($versions as $v)
<section class="workspace-card mb-3">
<div class="d-flex justify-content-between flex-wrap gap-2"><h2 class="h5 mb-1">Versão {{ $v->number }} <span class="status-pill {{ $v->state==='active'?'status-active':'' }}">{{ \App\Models\RecipeVersion::STATES[$v->state] }}</span></h2>
<small class="text-secondary">Rende {{ \App\Support\Money::quantityDisplay($v->yield_quantity) }} {{ $product->base_unit }}@if($v->activated_at) · em vigor desde {{ $v->activated_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }} por {{ $v->activatedBy?->name }}@endif @if($v->retired_at) · substituída em {{ $v->retired_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }}@endif · usada em {{ $used[$v->id] ?? 0 }} saída(s)</small></div>
@if($v->notes)<p class="small mb-2">{{ $v->notes }}</p>@endif
<div class="table-responsive"><table class="table table-sm align-middle mb-2"><thead><tr><th>Ingrediente</th><th>Quantidade</th><th>Base</th><th>Perda</th><th>Bruto por rendimento</th></tr></thead><tbody>
@foreach($v->components as $c)<tr><td>{{ $c->product->name }}</td><td>{{ \App\Support\Money::quantityDisplay($c->quantity) }} {{ $c->product->base_unit }}</td><td>{{ $c->basis==='net'?'Líquida':'Bruta' }}</td>
<td>{{ $c->basis==='net' ? str_replace('.', ',', (string) \Brick\Math\BigDecimal::of($c->loss_rate)->multipliedBy(100)->strippedOfTrailingZeros()).'%' : '—' }}</td><td>{{ \App\Support\Money::quantityDisplay((string) $c->gross()->toScale(6, \Brick\Math\RoundingMode::HalfUp)) }} {{ $c->product->base_unit }}</td></tr>@endforeach
</tbody></table></div>
@if($manage)
<div class="d-flex gap-2 flex-wrap">
@if($v->state==='draft')
<form method="post" action="{{ route('erp.command','recipe-activate') }}">@include('pos.key',['version'=>$v->version])<input type="hidden" name="recipe_id" value="{{ $v->id }}"><button class="btn btn-dark btn-sm">Pôr em vigor</button></form>
<form method="post" action="{{ route('erp.command','recipe-discard') }}">@include('pos.key',['version'=>$v->version])<input type="hidden" name="recipe_id" value="{{ $v->id }}"><button class="btn btn-outline-danger btn-sm">Descartar rascunho</button></form>
@elseif(! $draft)
<form method="post" action="{{ route('erp.command','recipe-copy') }}">@include('pos.key')<input type="hidden" name="recipe_id" value="{{ $v->id }}"><button class="btn btn-outline-dark btn-sm">Nova versão a partir desta</button></form>
@endif
</div>
@endif
</section>
@empty
<div class="workspace-card text-secondary mb-3">Este produto ainda não tem receita.</div>
@endforelse

@if($manage && ($draft || $versions->isEmpty()))
@php($rows = $draft ? $draft->components->map(fn ($c) => ['product_id' => $c->product_id, 'quantity' => \App\Support\Money::quantityInput($c->quantity), 'basis' => $c->basis, 'loss_percent' => $c->basis==='net' ? (string) \Brick\Math\BigDecimal::of($c->loss_rate)->multipliedBy(100)->strippedOfTrailingZeros() : ''])->all() : [])
@php($rows = old('components', $rows))
@php($rows = array_values($rows) + array_fill(0, count($rows) + 4, ['product_id' => '', 'quantity' => '', 'basis' => 'gross', 'loss_percent' => '']))
<section class="workspace-card"><h2 class="h5">{{ $draft ? 'Editar rascunho (versão '.$draft->number.')' : 'Criar receita' }}</h2>
<form method="post" action="{{ route('erp.command','recipe-save') }}">@include('pos.key', $draft ? ['version'=>$draft->version] : [])
@if($draft)<input type="hidden" name="recipe_id" value="{{ $draft->id }}">@else<input type="hidden" name="product_id" value="{{ $product->id }}">@endif
<div class="row g-3"><div class="col-md-4"><label class="form-label" for="yield">Rendimento ({{ $product->base_unit }})</label><input class="form-control" id="yield" name="yield_quantity" inputmode="decimal" required value="{{ old('yield_quantity', $draft ? \App\Support\Money::quantityInput($draft->yield_quantity) : '1') }}"></div>
<div class="col-md-8"><label class="form-label" for="notes">Notas</label><input class="form-control" id="notes" name="notes" maxlength="500" value="{{ old('notes',$draft?->notes) }}"></div></div>
<div class="table-responsive mt-3"><table class="table align-middle"><thead><tr><th>Ingrediente</th><th style="width:150px">Quantidade</th><th style="width:150px">Base</th><th style="width:130px">Perda %</th></tr></thead><tbody>
@foreach($rows as $i => $row)<tr>
<td><select class="form-select" name="components[{{ $i }}][product_id]" aria-label="Ingrediente da linha {{ $i + 1 }}"><option value="">—</option>@foreach($ingredients as $p)<option value="{{ $p->id }}" @selected(($row['product_id'] ?? '')==$p->id)>{{ $p->name }} ({{ $p->base_unit }})</option>@endforeach</select></td>
<td><input class="form-control" name="components[{{ $i }}][quantity]" inputmode="decimal" value="{{ $row['quantity'] ?? '' }}" aria-label="Quantidade da linha {{ $i + 1 }}"></td>
<td><select class="form-select" name="components[{{ $i }}][basis]" aria-label="Base da linha {{ $i + 1 }}"><option value="gross" @selected(($row['basis'] ?? 'gross')==='gross')>Bruta</option><option value="net" @selected(($row['basis'] ?? '')==='net')>Líquida</option></select></td>
<td><input class="form-control" name="components[{{ $i }}][loss_percent]" inputmode="decimal" value="{{ $row['loss_percent'] ?? '' }}" aria-label="Perda em percentagem da linha {{ $i + 1 }}"></td></tr>@endforeach
</tbody></table></div>
<p class="small text-secondary">Só produtos com «Controla stock» são ingredientes. A perda só se aplica a quantidades líquidas (0 a menos de 100%). Ingredientes à unidade são arredondados para cima no consumo. Linhas vazias são ignoradas.</p>
<button class="btn btn-dark">Guardar rascunho</button></form></section>
@endif
@endsection
