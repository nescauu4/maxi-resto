@php($rows = $purchase ? $purchase->lines->map(fn ($l) => ['product_id' => $l->product_id, 'quantity' => \App\Support\Money::quantityInput($l->quantity), 'unit_cost' => \App\Support\Money::quantityInput($l->unit_cost)])->all() : [])
@php($rows = old('lines', $rows))
@php($rows = array_values($rows) + array_fill(0, count($rows) + 5, ['product_id' => '', 'quantity' => '', 'unit_cost' => '']))
@if($suppliers->isEmpty() || $locations->isEmpty() || $products->isEmpty())<div class="alert alert-warning">Antes da primeira compra são precisos: um fornecedor ativo, um local de stock (ADM → Locais de stock) e produtos com «Controla stock» no catálogo.</div>@endif
<div class="row g-3"><div class="col-md-6"><label class="form-label" for="supplier">Fornecedor</label><select class="form-select" id="supplier" name="supplier_id" required><option value="">Selecione</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected(old('supplier_id',$purchase?->supplier_id)==$s->id)>{{ $s->name }}</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label" for="location">Local de receção</label><select class="form-select" id="location" name="location_id" required>@foreach($locations as $l)<option value="{{ $l->id }}" @selected(old('location_id',$purchase?->location_id)==$l->id)>{{ $l->name }}</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label" for="expected">Previsão de entrega</label><input class="form-control" type="date" id="expected" name="expected_at" value="{{ old('expected_at',$purchase?->expected_at?->format('Y-m-d')) }}"></div>
<div class="col-md-8"><label class="form-label" for="notes">Observações</label><input class="form-control" id="notes" name="notes" maxlength="500" value="{{ old('notes',$purchase?->notes) }}"></div></div>
<div class="table-responsive mt-3"><table class="table align-middle"><thead><tr><th>Produto</th><th style="width:170px">Quantidade (unid. base)</th><th style="width:190px">Custo unitário MZN</th></tr></thead><tbody>
@foreach($rows as $i => $row)<tr>
<td><select class="form-select" name="lines[{{ $i }}][product_id]" aria-label="Produto da linha {{ $i + 1 }}"><option value="">—</option>@foreach($products as $p)<option value="{{ $p->id }}" @selected(($row['product_id'] ?? '')==$p->id)>{{ $p->name }} ({{ $p->base_unit }})</option>@endforeach</select></td>
<td><input class="form-control" name="lines[{{ $i }}][quantity]" inputmode="decimal" value="{{ $row['quantity'] ?? '' }}" aria-label="Quantidade da linha {{ $i + 1 }}"></td>
<td><input class="form-control" name="lines[{{ $i }}][unit_cost]" inputmode="decimal" value="{{ $row['unit_cost'] ?? '' }}" aria-label="Custo unitário da linha {{ $i + 1 }}"></td></tr>@endforeach
</tbody></table></div>
<p class="small text-secondary">Linhas vazias são ignoradas. Para mais linhas, guarde o rascunho: aparecem novas linhas vazias. Quantidades e custos na unidade base (kg, L ou un).</p>
