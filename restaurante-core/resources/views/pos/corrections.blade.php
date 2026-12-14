<section class="workspace-card mt-4"><h2 class="h5">Correções comerciais</h2>
<p class="small text-secondary">A correção conserva a venda original e calcula o valor líquido a devolver. Não movimenta stock nem regista automaticamente desperdício.</p>
@forelse($adjustments as $adjustment)
<div class="border-top py-2"><strong class="small">#{{ $adjustment->id }} · {{ $adjustment->kind === 'cancel' ? 'Cancelamento' : 'Devolução parcial' }} · {{ \App\Support\Money::display($adjustment->amount_cents) }}</strong><p class="small mb-1">{{ $adjustment->reason }}</p>
@foreach($adjustmentLines->get($adjustment->id,collect()) as $item)<p class="small mb-0">{{ $item->name }} · {{ \App\Support\Money::quantityDisplay($item->quantity) }} {{ $item->unit }} · {{ $item->physical_state === 'used' ? 'Já usado' : 'Ainda não usado' }}{{ $item->destination ? ' · '.$item->destination : '' }}</p>@endforeach
</div>
@empty<p class="small text-secondary">Sem correções.</p>@endforelse
@if($canReceive && $correctableLines->isEmpty() && $adjustments->isNotEmpty())<p class="small text-secondary mt-3 mb-0">Todas as quantidades desta venda já foram corrigidas.</p>
@elseif($canReceive)
@can('sales.confirm')
<details class="mt-3"><summary>Devolver uma parcela ou cancelar o restante</summary>
<form method="post" action="{{ route('pos.command','adjust') }}" class="mt-3">@include('pos.key',['version'=>$sale->version])
<input type="hidden" name="sale_id" value="{{ $sale->id }}">
<label class="form-label" for="adjust-kind">Tipo de correção</label><select class="form-select mb-3" id="adjust-kind" name="kind"><option value="return">Devolver uma quantidade da linha selecionada</option><option value="cancel">Cancelar todas as quantidades ainda não corrigidas</option></select>
<label class="form-label" for="adjust-line">Linha para devolução parcial</label><select class="form-select mb-3" id="adjust-line" name="line_id">
@foreach($correctableLines as $line)<option value="{{ $line->id }}">{{ $line->name }} · original {{ \App\Support\Money::quantityDisplay($line->quantity) }} {{ $line->unit }} · já corrigido {{ \App\Support\Money::quantityDisplay((string) ($returned->get($line->id)?->quantity ?? '0')) }}</option>@endforeach</select>
<label class="form-label" for="adjust-quantity">Quantidade a devolver (apenas na devolução parcial)</label><input class="form-control mb-3" id="adjust-quantity" name="quantity" inputmode="decimal" value="1">
<label class="form-label" for="physical-state">Uso físico da parcela</label><select class="form-select mb-3" name="physical_state" id="physical-state" required><option value="">Selecione</option><option value="not_used">Ainda não usado</option><option value="used">Já usado</option></select>
<label class="form-label" for="destination">Destino físico (obrigatório se já usado)</label><input class="form-control" id="destination" name="destination" maxlength="300">
<p class="small text-secondary mt-2">No cancelamento total, o estado e destino aplicam-se a todas as parcelas restantes. Se forem diferentes, registe devoluções por linha.</p>
@include('pos.approval',['prefix'=>'adjust'])
<button class="btn btn-outline-danger mt-3">Autorizar correção da venda</button></form></details>
@endcan
@endif
</section>

