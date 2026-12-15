@extends('mvl.layout')
@section('heading', 'Diagnóstico da ligação')
@section('back', route('mvl.index'))
@section('mvl-content')
<p class="small text-secondary">Mostra o que este telemóvel e o servidor veem da ligação, para o ensaio de rede (MVL-06). Não altera nenhuma configuração.</p>
<section class="mb-4" aria-labelledby="diag-server"><h2 class="h6" id="diag-server">No servidor</h2>
<dl class="audit-values">
<dt>Endereço usado</dt><dd>{{ $address }}</dd>
<dt>HTTPS</dt><dd>@if($secure)Sim @elseif($loopback)Não — aberto no próprio servidor, onde o navegador dispensa HTTPS; nos telemóveis será preciso.@else<span class="text-danger">Não</span> — sem HTTPS o telemóvel não instala a aplicação nem mostra a página «Sem ligação».@endif</dd>
<dt>Endereço deste telemóvel</dt><dd>{{ $ip }}</dd>
<dt>APP_URL</dt><dd>{{ $appUrl }}@unless($appUrlMatches) <span class="text-danger">— diferente do endereço usado</span>@endunless</dd>
<dt>Cookie de sessão só por HTTPS</dt><dd>{{ $secureCookie ? 'Sim' : 'Não' }}@if($secure && ! $secureCookie) <span class="text-danger">— com HTTPS deve ser «Sim» (SESSION_SECURE_COOKIE=true)</span>@endif</dd>
<dt>Wi-Fi de clientes</dt><dd>@if($networks === [])Não configurado: os clientes alcançam as mesmas páginas que a equipa (o login continua a ser pedido).@else{{ implode(', ', $networks) }} — daqui só se abre o menu da mesa.@endif
@if($invalidNetworks !== [])<span class="text-danger d-block">Endereços inválidos e ignorados: {{ implode(', ', $invalidNetworks) }}</span>@endif</dd>
<dt>Hora do servidor</dt><dd>{{ $serverTime }}</dd>
</dl></section>
<section class="mb-4" aria-labelledby="diag-phone" data-pwa-diagnostics data-ping="{{ route('mvl.diagnostics.ping') }}" data-scope="{{ route('mvl.index', absolute: false) }}"><h2 class="h6" id="diag-phone">Neste telemóvel</h2>
<dl class="audit-values">
<dt>Contexto seguro</dt><dd data-diag="secure">A verificar…</dd>
<dt>Aplicação (service worker)</dt><dd data-diag="sw">A verificar…</dd>
<dt>Aberto como aplicação instalada</dt><dd data-diag="standalone">A verificar…</dd>
<dt>Rede indicada pelo telemóvel</dt><dd data-diag="online">A verificar…</dd>
<dt>Tempo de resposta do servidor</dt><dd data-diag="latency">A medir…</dd>
<dt>Diferença de relógio</dt><dd data-diag="clock">A medir…</dd>
</dl>
<button type="button" class="btn btn-outline-dark btn-sm" data-diag-run>Medir de novo</button></section>
<p class="small text-secondary">Copie estes valores para a ficha do ensaio. Os resultados dependem do telemóvel, do Wi-Fi e do certificado instalados no restaurante.</p>
@endsection
