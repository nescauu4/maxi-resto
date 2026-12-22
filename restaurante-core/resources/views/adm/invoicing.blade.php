@extends('adm.layout')
@section('heading', 'Faturação')
@section('description', 'Dados fiscais do restaurante, IVA e emissão de faturas. Confirme cada valor com o contabilista.')
@section('adm-content')
@php($live = $establishment->live_at !== null)
@php($charges = (string) old('charges_vat', $settings ? (int) $settings->charges_vat : 1) === '1')
<div class="notice {{ $problem ? 'wait' : ($live ? 'good' : 'wait') }} mb-3" role="status">@include('ui.icon', ['name' => $problem || ! $live ? 'CircleAlert' : 'CircleCheck'])<div>
@if($problem)<strong>Não estão a sair faturas.</strong> {{ $problem }}
@elseif($live)<strong>As faturas estão ligadas.</strong> Cada venda paga recebe a sua fatura, com número seguido.
@else<strong>As faturas saem em ensaio.</strong> Levam a marca «ENSAIO», têm números à parte e não têm valor fiscal. As reais começam depois da base limpa.@endif</div></div>
<form method="post" action="{{ route('adm.invoicing.update') }}" class="panel pad mb-4">@csrf @method('PUT')<input type="hidden" name="version" value="{{ $settings?->version ?? 0 }}">
<h2 class="h5">Dados que saem na fatura</h2>
<div class="row g-3">
<div class="col-md-8"><label class="form-label" for="legal-name">Nome legal do restaurante</label><input class="form-control" id="legal-name" name="legal_name" value="{{ old('legal_name', $establishment->legal_name) }}" maxlength="160" required></div>
<div class="col-md-4"><label class="form-label" for="nuit">NUIT</label><input class="form-control" id="nuit" name="nuit" value="{{ old('nuit', $settings?->nuit) }}" inputmode="numeric" maxlength="11" pattern="[0-9 ]{9,11}" title="O NUIT tem 9 algarismos" required></div>
<div class="col-12"><label class="form-label" for="fiscal-address">Morada</label><input class="form-control" id="fiscal-address" name="address" value="{{ old('address', $establishment->address) }}" maxlength="255" required></div>
<div class="col-md-4"><label class="form-label" for="charges-vat">O restaurante cobra IVA?</label><select class="form-select" id="charges-vat" name="charges_vat"><option value="1" @selected($charges)>Sim</option><option value="0" @selected(! $charges)>Não</option></select></div>
<div class="col-md-4">@if($rates->where('active', true)->isEmpty())<label class="form-label" for="standard-rate">Taxa normal do IVA (%)</label><input class="form-control" id="standard-rate" name="standard_rate" value="{{ old('standard_rate', '16') }}" inputmode="decimal" maxlength="6">
@else<label class="form-label" for="default-rate">Taxa normal</label><select class="form-select" id="default-rate" name="default_tax_rate_id">@foreach($rates->where('active', true) as $rate)<option value="{{ $rate->id }}" @selected((int) old('default_tax_rate_id', $settings?->default_tax_rate_id) === $rate->id)>{{ \App\Models\TaxRate::label($rate->name, $rate->rate_bp) }}</option>@endforeach</select>@endif</div>
<div class="col-md-4"><label class="form-label" for="vat-note">Se não cobra: menção na fatura</label><input class="form-control" id="vat-note" name="vat_note" value="{{ old('vat_note', $settings?->vat_note) }}" maxlength="200" placeholder="A que o contabilista indicar"></div>
<div class="col-12"><label class="form-label" for="authorization">Autorização da Autoridade Tributária</label><input class="form-control" id="authorization" name="authorization" value="{{ old('authorization', $settings?->authorization) }}" maxlength="160" placeholder="Número e data do despacho, ou a referência que a AT lhe deu"><div class="form-text">Sai impressa na fatura. É obrigatória para emitir faturas reais{{ $live ? '.' : '; em ensaio pode ficar vazia.' }}</div></div>
</div>
<p class="small text-secondary mt-3 mb-2">Os preços do catálogo já incluem o IVA: o sistema separa-o na fatura e o cliente paga o preço do menu.</p>
<label class="toggleField d-flex align-items-center gap-2"><input class="form-check-input mt-0" type="checkbox" name="enabled" value="1" @checked(old('enabled', $settings?->enabled))>Emitir fatura em cada venda paga</label>
@include('adm.partials.confirm', ['formId' => 'invoicing', 'consequence' => 'Vale para as próximas faturas. As já emitidas não mudam. Fica na auditoria com o seu nome.'])
<button class="btn mainBtn mt-3">Guardar</button></form>

<div class="panel tableBox mb-3"><div class="panelTop"><h2>Taxas de IVA</h2><button type="button" class="btn basic" data-open="nova-taxa">@include('ui.icon', ['name' => 'Plus'])Nova taxa</button></div><table class="table gridTable"><thead><tr><th>Taxa</th><th>Percentagem</th><th>Motivo na fatura</th><th>Estado</th><th><span class="visually-hidden">Ações</span></th></tr></thead><tbody>
@forelse($rates as $rate)<tr><td class="fw-semibold">{{ $rate->name }}@if($settings?->default_tax_rate_id === $rate->id) <span class="flag blue">Normal</span>@endif</td><td>{{ \App\Models\TaxRate::percent($rate->rate_bp) }}</td><td>{{ $rate->note ?? '—' }}</td><td><span class="flag {{ $rate->active ? 'good' : 'grey' }}">{{ $rate->active ? 'Ativa' : 'Inativa' }}</span></td>
<td class="text-end">@if($settings?->default_tax_rate_id !== $rate->id)<details class="text-start"><summary class="btn basic tiny">{{ $rate->active ? 'Desativar' : 'Ativar' }}</summary><form class="mt-2" method="post" action="{{ route('adm.invoicing.rates.toggle', $rate->id) }}">@csrf<input type="hidden" name="active" value="{{ $rate->active ? 0 : 1 }}"><label class="form-label small" for="rate-reason-{{ $rate->id }}">Motivo</label><input class="form-control form-control-sm mb-2" id="rate-reason-{{ $rate->id }}" name="reason" minlength="5" maxlength="500" required><button class="btn mainBtn tiny">Confirmar</button></form></details>@endif</td></tr>
@empty<tr><td colspan="5" class="text-center text-secondary py-4">A taxa normal é criada quando guardar os dados acima.</td></tr>@endforelse
</tbody></table></div>
<p class="small text-secondary">Um produto com outra taxa (reduzida ou isenta) escolhe-a na sua ficha, em Produtos. A percentagem de uma taxa não se edita: crie outra e passe a usá-la.</p>
<x-drawer id="nova-taxa" title="Nova taxa de IVA"><form class="editForm" method="post" action="{{ route('adm.invoicing.rates.store') }}">@csrf
<label for="rate-name">Nome<input class="form-control" id="rate-name" name="name" maxlength="60" required placeholder="Ex.: Isento"></label>
<label for="rate-percent">Percentagem<input class="form-control" id="rate-percent" name="rate" inputmode="decimal" maxlength="6" required placeholder="0"></label>
<label for="rate-note">Motivo na fatura (obrigatório com 0%)<input class="form-control" id="rate-note" name="note" maxlength="200" placeholder="A menção legal que o contabilista indicar"></label>
<label for="rate-reason">Motivo da criação<input class="form-control" id="rate-reason" name="reason" minlength="5" maxlength="500" required></label>
<button class="btn mainBtn">Criar taxa</button></form></x-drawer>
@endsection
