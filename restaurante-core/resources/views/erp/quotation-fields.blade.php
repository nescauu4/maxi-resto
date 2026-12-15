@php($products = $products ?? \App\Models\Product::where('establishment_id', auth()->user()->establishment_id)->where('active', true)->orderBy('name')->get())
@php($rows = $quotation ? $quotation->lines->map(fn ($l) => ['product_id' => $l->product_id, 'quantity' => \App\Support\Money::quantityInput($l->quantity), 'unit_price' => \App\Support\Money::quantityInput($l->unit_price)])->all() : [])
@php($rows = old('lines', $rows))
@php($rows = array_values($rows) + array_fill(0, count($rows) + 4, ['product_id' => '', 'quantity' => '', 'unit_price' => '']))
<div class="row g-3 mt-1"><div class="col-md-4"><label class="form-label" for="q-terms-kind">Pagamento</label><select class="form-select" id="q-terms-kind" name="payment_terms">@foreach(\App\Models\Quotation::TERMS as $k=>$l)<option value="{{ $k }}" @selected(old('payment_terms',$quotation?->payment_terms)===$k)>{{ $l }}</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label" for="q-valid">Válida até</label><input class="form-control" type="date" id="q-valid" name="valid_until" value="{{ old('valid_until',$quotation?->valid_until?->format('Y-m-d')) }}"></div>
<div class="col-md-4"><label class="form-label" for="q-expected">Previsão de entrega</label><input class="form-control" type="date" id="q-expected" name="expected_at" value="{{ old('expected_at',$quotation?->expected_at?->format('Y-m-d')) }}"></div>
<div class="col-12"><label class="form-label" for="q-terms">Condições (sinal acordado, entregas, observações)</label><input class="form-control" id="q-terms" name="terms" maxlength="500" value="{{ old('terms',$quotation?->terms) }}"></div></div>
<div class="table-responsive mt-3"><table class="table align-middle"><thead><tr><th>Produto</th><th style="width:160px">Quantidade</th><th style="width:200px">Preço unitário MZN</th></tr></thead><tbody>
@foreach($rows as $i => $row)<tr>
<td><select class="form-select" name="lines[{{ $i }}][product_id]" aria-label="Produto da linha {{ $i + 1 }}"><option value="">—</option>@foreach($products as $p)<option value="{{ $p->id }}" @selected(($row['product_id'] ?? '')==$p->id)>{{ $p->name }} ({{ $p->base_unit }})</option>@endforeach</select></td>
<td><input class="form-control" name="lines[{{ $i }}][quantity]" inputmode="decimal" value="{{ $row['quantity'] ?? '' }}" aria-label="Quantidade da linha {{ $i + 1 }}"></td>
<td><input class="form-control" name="lines[{{ $i }}][unit_price]" inputmode="decimal" value="{{ $row['unit_price'] ?? '' }}" placeholder="Preço do catálogo" aria-label="Preço da linha {{ $i + 1 }}"></td></tr>@endforeach
</tbody></table></div>
<p class="small text-secondary mb-0">Sem preço, usa o preço do catálogo em vigor. Um preço abaixo do catálogo exige, ao emitir, alguém com direito a alterar preços. Linhas vazias são ignoradas.</p>
