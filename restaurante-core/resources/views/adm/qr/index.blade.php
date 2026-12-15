@extends('adm.layout')
@section('heading', 'QR das mesas')
@section('description', 'Código QR de cada mesa para o cliente ver o menu e fazer pedidos. Os pedidos esperam sempre a aprovação do garçom ou do caixa.')
@section('actions')<a class="btn btn-dark" href="{{ route('adm.qr.print', ['endereco' => $base['url']]) }}">Imprimir todos</a>@endsection
@section('adm-content')
@if(! $base['local'] && str_starts_with($base['url'], 'http://'))<div class="alert alert-info" role="status">O endereço <strong>{{ $base['url'] }}</strong> não usa HTTPS: o menu funciona, mas o telemóvel não guarda os ficheiros da página nem mostra o aviso «Sem ligação» (MVL-D).</div>@endif
@if($base['expected'])<div class="alert alert-warning" role="alert">O sistema está configurado para <strong>{{ $base['expected'] }}</strong> (HTTPS), mas o QR usaria <strong>{{ $base['url'] }}</strong>. Os telemóveis devem abrir o endereço do certificado: indique {{ $base['expected'] }}.</div>@endif
@if($base['local'])<div class="alert alert-warning" role="alert">Abriu o ADM pelo endereço <strong>{{ $base['url'] }}</strong>, que só funciona no próprio servidor. Ao imprimir, indique o endereço do servidor na rede do restaurante (por exemplo http://192.168.1.10:8000).</div>@endif
<form method="get" action="{{ route('adm.qr.print') }}" class="filter-bar row g-2 mb-4"><div class="col-md-9"><label class="form-label small" for="endereco">Endereço do servidor na rede do restaurante (vai no QR)</label>
<input class="form-control" id="endereco" name="endereco" value="{{ $base['url'] }}" maxlength="200" inputmode="url"></div>
<div class="col-md-3 d-flex align-items-end"><button class="btn btn-outline-dark w-100">Imprimir com este endereço</button></div></form>
<div class="table-responsive list-panel"><table class="table align-middle mb-0"><thead><tr><th>Mesa</th><th>Salão</th><th>QR</th><th>Sessões abertas</th><th><span class="visually-hidden">Ações</span></th></tr></thead><tbody>
@forelse($tables as $table)
<tr><td class="fw-semibold">{{ $table->code }} · {{ $table->name }}@if(! $table->active) <span class="status-pill">Inativa</span>@endif</td><td>{{ $table->hall->name }}</td>
<td>{{ $table->qr_issued_at ? 'Emitido em '.$table->qr_issued_at->timezone('Africa/Maputo')->format('d/m/Y H:i') : 'Sem QR' }}</td><td>{{ $sessions[$table->id] ?? 0 }}</td>
<td class="text-end">
<details class="text-start"><summary class="btn btn-outline-dark btn-sm">{{ $table->qr_issued_at ? 'Renovar ou revogar' : 'Emitir QR' }}</summary>
<form method="post" action="{{ route('adm.qr.change', [$table->id, 'emitir']) }}" class="mt-2">@csrf<input type="hidden" name="version" value="{{ $table->version }}">
<label class="form-label small" for="reason-{{ $table->id }}">Motivo</label><input class="form-control form-control-sm mb-2" id="reason-{{ $table->id }}" name="reason" minlength="5" maxlength="500" required value="{{ $table->qr_issued_at ? '' : 'Primeira emissão do QR da mesa' }}">
<label class="form-label small" for="password-{{ $table->id }}">A sua palavra-passe</label><input class="form-control form-control-sm mb-2" id="password-{{ $table->id }}" type="password" name="current_password" autocomplete="current-password" required>
<button class="btn btn-dark btn-sm">{{ $table->qr_issued_at ? 'Renovar (o QR atual deixa de funcionar)' : 'Emitir QR' }}</button>
@if($table->qr_issued_at)<button class="btn btn-outline-danger btn-sm" formaction="{{ route('adm.qr.change', [$table->id, 'revogar']) }}">Revogar</button>
<a class="btn btn-outline-dark btn-sm" href="{{ route('adm.qr.print', ['mesa' => $table->id, 'endereco' => $base['url']]) }}">Imprimir</a>@endif
</form></details></td></tr>
@empty<tr><td colspan="5" class="text-center text-secondary py-5">Ainda não há mesas. Crie-as em «Mesas».</td></tr>@endforelse
</tbody></table></div>
<p class="small text-secondary mt-3">Renovar ou revogar termina as sessões de clientes ainda sem pedido aprovado nessa mesa. Os clientes com pedidos aprovados continuam até o atendimento ser encerrado.</p>
@endsection
