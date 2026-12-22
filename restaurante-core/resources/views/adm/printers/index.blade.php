@extends('adm.layout')
@section('heading', 'Impressoras')
@section('description', 'Como o serviço de impressão chega a cada impressora, que impressora usa cada caixa e ecrã de cozinha, e o que foi impresso.')
@section('adm-content')
@php($documents = ['sale_receipt' => 'Comprovativo', 'invoice' => 'Fatura', 'kitchen_ticket' => 'Cozinha', 'snack_bar_ticket' => 'Snack bar', 'printer_test' => 'Página de teste', 'drawer' => 'Abertura da gaveta'])
<section class="mb-4" aria-labelledby="service-title">
<h2 class="h5" id="service-title">Serviço de impressão</h2>
@if($seen !== null && $seen < 30)
<p class="mb-1"><span class="flag good">A correr</span> Última verificação há {{ $seen }} s. {{ $waiting }} {{ $waiting === 1 ? 'cópia' : 'cópias' }} na fila.</p>
@else
<div class="alert alert-warning" role="status"><strong>{{ $seen === null ? 'O serviço de impressão não está a correr.' : 'O serviço de impressão parou há '.intdiv($seen, 60).' min.' }}</strong>
As cópias ficam na fila ({{ $waiting }} agora) até ele arrancar. No servidor: <code>scripts\iniciar-impressao.ps1</code>. Sem impressora configurada, os caixas e a cozinha continuam a imprimir pelo navegador.</div>
@endif
</section>

<section class="mb-4" aria-labelledby="printers-title">
<h2 class="h5" id="printers-title">Impressoras</h2>
<p class="small text-secondary">Uma impressora é um dispositivo do tipo «Impressora», criado em <a href="{{ route('adm.installation.index', 'devices') }}">Dispositivos</a>. Só imprime depois de ativada: carregue em «Ativar» e depois em «Emitir credencial». Aqui indica-se como o servidor chega a ela. Os modelos têm de ser ensaiados antes do uso real (largura, acentos, corte).</p>
<p class="small text-secondary">A impressora da cozinha e a do snack bar imprimem sozinhas a sua parte de cada pedido enviado. O gerente escolhe o que pertence a cada uma, por categoria, em <a href="{{ route('pos.catalog') }}">Produtos</a> → Mais → «Cozinha ou snack bar». Sem impressora do snack bar, o pedido inteiro sai na da cozinha.</p>
<div class="panel tableBox"><table class="table gridTable"><thead><tr><th>Impressora</th><th>Ligação</th><th>Papel e caracteres</th><th><span class="visually-hidden">Ações</span></th></tr></thead><tbody>
@forelse($printers as $printer)
@php($setting = $printer->printerSetting)
<tr data-printer="{{ $printer->code }}"><td class="fw-semibold">{{ $printer->code }} · {{ $printer->name }}@unless($printer->active) <span class="flag grey">Inativa</span>@endunless
@if($setting?->station)<span class="d-block small fw-normal">Imprime sozinha os pedidos: {{ \App\Models\Category::STATIONS[$setting->station] }}</span>@endif
@if($setting?->drawer_pin)<span class="d-block small fw-normal">Abre a gaveta do dinheiro</span>@endif</td>
<td>{{ $setting ? $setting->target : 'Por configurar' }}</td>
<td>{{ $setting ? \App\Models\PrinterSetting::COLUMNS[$setting->columns].' · '.\App\Models\PrinterSetting::ENCODINGS[$setting->encoding].($setting->cut ? ' · corte' : '') : '—' }}</td>
<td class="text-end">
@unless($printer->active)<a class="btn basic tiny" href="{{ route('adm.installation.edit', ['kind' => 'devices', 'id' => $printer->id]) }}">Ativar</a>@endunless
@if($printer->active && $setting)<form method="post" action="{{ route('adm.printers.test', $printer->id) }}" class="d-inline">@csrf<button class="btn basic tiny">Imprimir página de teste</button></form>@endif
@if($printer->active && $setting?->drawer_pin)<form method="post" action="{{ route('adm.printers.drawer', $printer->id) }}" class="d-inline">@csrf<button class="btn basic tiny">Testar gaveta</button></form>@endif
<details class="mt-1"><summary class="btn basic tiny">Configurar</summary>
<form method="post" action="{{ route('adm.printers.configure', $printer->id) }}" class="mt-2 text-start">@csrf<input type="hidden" name="version" value="{{ $setting?->version ?? 0 }}">
<label class="form-label small" for="connection-{{ $printer->id }}">Ligação</label>
<select class="form-select form-select-sm mb-2" id="connection-{{ $printer->id }}" name="connection">@foreach(\App\Models\PrinterSetting::CONNECTIONS as $code => $label)<option value="{{ $code }}" @selected($setting?->connection === $code)>{{ $label }}</option>@endforeach</select>
<label class="form-label small" for="target-{{ $printer->id }}">Endereço</label>
<input class="form-control form-control-sm mb-2" id="target-{{ $printer->id }}" name="target" value="{{ $setting?->target }}" maxlength="200" required placeholder="192.168.1.50:9100 ou \\SERVIDOR\Recibos">
<label class="form-label small" for="columns-{{ $printer->id }}">Papel</label>
<select class="form-select form-select-sm mb-2" id="columns-{{ $printer->id }}" name="columns">@foreach(\App\Models\PrinterSetting::COLUMNS as $code => $label)<option value="{{ $code }}" @selected(($setting?->columns ?? 48) === $code)>{{ $label }}</option>@endforeach</select>
<label class="form-label small" for="encoding-{{ $printer->id }}">Caracteres</label>
<select class="form-select form-select-sm mb-2" id="encoding-{{ $printer->id }}" name="encoding">@foreach(\App\Models\PrinterSetting::ENCODINGS as $code => $label)<option value="{{ $code }}" @selected(($setting?->encoding ?? 'cp860') === $code)>{{ $label }}</option>@endforeach</select>
<label class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="cut" value="1" @checked($setting?->cut ?? true)> <span class="form-check-label">Cortar o papel no fim</span></label>
<label class="form-label small" for="station-{{ $printer->id }}">Pedidos que imprime sozinha</label>
<select class="form-select form-select-sm mb-2" id="station-{{ $printer->id }}" name="station"><option value="">Nenhuns</option>@foreach(\App\Models\Category::STATIONS as $code => $label)<option value="{{ $code }}" @selected($setting?->station === $code)>{{ $label }}</option>@endforeach</select>
<label class="form-label small" for="drawer-{{ $printer->id }}">Gaveta do dinheiro ligada a esta impressora</label>
<select class="form-select form-select-sm mb-2" id="drawer-{{ $printer->id }}" name="drawer_pin"><option value="">Não</option>@foreach(\App\Models\PrinterSetting::DRAWER_PINS as $code => $label)<option value="{{ $code }}" @selected($setting?->drawer_pin === $code)>{{ $label }}</option>@endforeach</select>
<label class="form-label small" for="reason-{{ $printer->id }}">Motivo</label><input class="form-control form-control-sm mb-2" id="reason-{{ $printer->id }}" name="reason" minlength="5" maxlength="500" required>
<button class="btn mainBtn tiny">Guardar</button>
</form></details></td></tr>
@empty<tr><td colspan="4" class="text-center text-secondary py-5">Ainda não há impressoras. Crie um dispositivo do tipo «Impressora» em Dispositivos.</td></tr>@endforelse
</tbody></table></div>
</section>

<section class="mb-4" aria-labelledby="terminals-title">
<h2 class="h5" id="terminals-title">Caixas e cozinha</h2>
<p class="small text-secondary">Os comprovativos de cada caixa e os pedidos impressos em cada ecrã de cozinha saem na impressora escolhida. «Navegador» mantém a impressão pela janela do navegador.</p>
<div class="panel tableBox"><table class="table gridTable"><thead><tr><th>Dispositivo</th><th>Imprime em</th></tr></thead><tbody>
@forelse($terminals as $terminal)
<tr data-terminal="{{ $terminal->code }}"><td class="fw-semibold">{{ $terminal->code }} · {{ $terminal->name }} <span class="small fw-normal text-secondary">{{ $terminal->kind === 'POS' ? 'caixa' : 'cozinha' }}</span></td>
<td><form method="post" action="{{ route('adm.printers.assign', $terminal->id) }}" class="row g-2 align-items-end">@csrf<input type="hidden" name="version" value="{{ $terminal->version }}">
<div class="col-md-5"><label class="form-label small visually-hidden" for="printer-{{ $terminal->id }}">Impressora de {{ $terminal->name }}</label>
<select class="form-select form-select-sm" id="printer-{{ $terminal->id }}" name="printer_id"><option value="">Navegador</option>@foreach($ready as $printer)<option value="{{ $printer->id }}" @selected($terminal->printer_id === $printer->id)>{{ $printer->name }}</option>@endforeach</select>
@if($terminal->printer_id && ! $ready->contains('id', $terminal->printer_id))<span class="small text-danger">A impressora escolhida está inativa ou sem configuração: imprime pelo navegador.</span>@endif</div>
<div class="col-md-5"><label class="form-label small visually-hidden" for="assign-reason-{{ $terminal->id }}">Motivo</label><input class="form-control form-control-sm" id="assign-reason-{{ $terminal->id }}" name="reason" minlength="5" maxlength="500" required placeholder="Motivo"></div>
<div class="col-md-2"><button class="btn basic tiny w-100">Guardar</button></div></form></td></tr>
@empty<tr><td colspan="2" class="text-center text-secondary py-4">Ainda não há caixas nem ecrãs de cozinha.</td></tr>@endforelse
</tbody></table></div>
</section>

<section aria-labelledby="jobs-title">
<div class="panel tableBox"><div class="panelTop"><h2 id="jobs-title">Últimas cópias enviadas às impressoras</h2></div><table class="table gridTable"><thead><tr><th>Pedida</th><th>Documento</th><th>Impressora</th><th>Estado</th></tr></thead><tbody>
@forelse($jobs as $job)
<tr><td>{{ $job->requested_at->timezone('Africa/Maputo')->format('d/m H:i:s') }}<span class="d-block text-secondary">{{ $job->origin === 'auto' ? 'Automática' : $job->requester->name }}</span></td>
<td>{{ $documents[$job->document_type] }}@unless(in_array($job->document_type, ['printer_test', 'drawer'], true)) {{ $job->document_type === 'invoice' ? $invoices[$job->document_id] ?? '' : '#'.$job->document_id }} · {{ $job->label() }}@endunless</td>
<td>{{ $job->printer?->name }}</td>
<td>{{ \App\Models\PrintJob::STATES[$job->state] }}@if($job->attempts > 1) · {{ $job->attempts }} tentativas @endif
@if($job->last_error)<span class="d-block {{ in_array($job->state, ['failed', 'uncertain'], true) ? 'text-danger' : 'text-secondary' }}">{{ $job->last_error }}</span>@endif</td></tr>
@empty<tr><td colspan="4" class="text-center text-secondary py-4">Ainda não foi enviada nenhuma cópia a uma impressora.</td></tr>@endforelse
</tbody></table></div>
<p class="small text-secondary mt-2">«Enviado à impressora» quer dizer que a impressora aceitou a cópia, não que o papel saiu. Um envio interrompido fica «Resultado incerto» e nunca é repetido sozinho: verifique o papel e, se for preciso, reimprima (fica marcado como reimpressão).</p>
</section>
@endsection
