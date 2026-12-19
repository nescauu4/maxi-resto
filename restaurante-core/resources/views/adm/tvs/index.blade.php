@extends('adm.layout')
@section('heading', 'TVs')
@section('description', 'Cada TV tem a sua programação. Nada chega a uma TV antes de ser publicado nela, e a TV só troca de conteúdo depois de descarregar tudo.')
@section('actions')<a class="btn btn-outline-dark" href="{{ route('adm.tvs.media') }}">Imagens e vídeos</a>@endsection
@section('adm-content')
<section class="mb-5" aria-labelledby="screens-title">
<h2 class="h5" id="screens-title">Programação das TVs</h2>
<p class="small text-secondary">Para ligar uma TV: no browser da TV abra <code>{{ url('/tv') }}</code> e introduza a credencial da TV emitida em Dispositivos. A TV pede o seu conteúdo a cada 30 segundos; sem servidor continua a passar a última publicação completa.@if(! request()->isSecure()) Sem HTTPS a TV não guarda o leitor: se reiniciar sem o servidor, fica sem conteúdo até ele voltar.@endif</p>
@forelse($tvs as $tv)
@php($screen = $screens[$tv->id] ?? null)
@php($publication = $publications[$tv->id] ?? null)
@php($draft = $drafts[$tv->id])
@php($tvSlots = $slots[$tv->id] ?? collect())
<article class="workspace-card mb-4" data-tv="{{ $tv->code }}" aria-labelledby="tv-{{ $tv->id }}">
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
<div><h3 class="h5 mb-1" id="tv-{{ $tv->id }}">{{ $tv->code }} · {{ $tv->name }}@unless($tv->active) <span class="status-pill">Inativa</span>@endunless</h3>
<p class="small text-secondary mb-0">
@if($screen?->online())<span class="status-pill status-active">Ligada</span> último pedido há {{ (int) $screen->last_seen_at->diffInSeconds(now()) }} s
@elseif($screen?->last_seen_at)<span class="status-pill">Sem sinal</span> desde {{ $screen->last_seen_at->timezone(config('restaurant.timezone'))->format('d/m/Y H:i') }}
@else<span class="status-pill">Nunca ligada</span>@endif
@if($publication) · Publicação n.º {{ $publication->number }} de {{ $publication->published_at->timezone(config('restaurant.timezone'))->format('d/m/Y H:i') }} ({{ $publication->publisher->name }})@else · Sem publicação @endif
@if($publication && $screen?->acknowledged_number !== $publication->number) · <strong>{{ $screen?->acknowledged_number ? 'A TV ainda passa a n.º '.$screen->acknowledged_number.' (a descarregar a nova ou com erro)' : 'A TV ainda não confirmou nenhuma publicação' }}</strong>@elseif($publication) · a TV confirmou que a passa @endif
</p>
@if($screen?->last_error)<p class="small text-danger mb-0">Último aviso da TV: {{ $screen->last_error }}</p>@endif
</div>
<div class="d-flex gap-2 flex-wrap">
<a class="btn btn-outline-dark btn-sm" href="{{ route('adm.tvs.preview', $tv->id) }}" target="_blank" rel="noopener">Pré-visualizar</a>
@php($unchanged = $publication && $publication->checksum === $draft['checksum'])
<form method="post" action="{{ route('adm.tvs.publish', $tv->id) }}">@csrf<input type="hidden" name="checksum" value="{{ $draft['checksum'] }}">
<button class="btn btn-dark btn-sm" @disabled($draft['problems'] !== [] || $unchanged || ! $tv->active)>Publicar nesta TV</button></form>
</div></div>
@if($draft['problems'] !== [])<div class="alert alert-warning small" role="status"><strong>Ainda não pode publicar:</strong><ul class="mb-0">@foreach($draft['problems'] as $problem)<li>{{ $problem }}</li>@endforeach</ul></div>
@elseif($unchanged)<p class="small text-secondary">A publicação em vigor já corresponde a esta programação.</p>
@else<p class="small"><span class="status-pill">Por publicar</span> Há alterações que esta TV ainda não recebeu.</p>@endif
<div class="row g-4">
<div class="col-lg-5">
<form method="post" action="{{ route('adm.tvs.configure', $tv->id) }}">@csrf @method('put')<input type="hidden" name="version" value="{{ $screen?->version ?? 0 }}">
<label class="form-label small" for="default-{{ $tv->id }}">Playlist principal (fora dos horários)</label>
<div class="d-flex gap-2"><select class="form-select form-select-sm" id="default-{{ $tv->id }}" name="default_playlist_id" required><option value="">Escolha…</option>@foreach($playlists as $playlist)<option value="{{ $playlist->id }}" @selected($screen?->default_playlist_id === $playlist->id)>{{ $playlist->name }}</option>@endforeach</select>
<button class="btn btn-outline-dark btn-sm">Guardar</button></div></form>
</div>
<div class="col-lg-7">
<p class="form-label small mb-1">Horários diários (hora de Maputo)</p>
@if($tvSlots->isEmpty())<p class="small text-secondary">Sem horários: passa sempre a playlist principal.</p>@else
<ul class="list-unstyled small mb-2">@foreach($tvSlots as $slot)<li class="d-flex justify-content-between align-items-center border-bottom py-1"><span>{{ \App\Models\TvScheduleSlot::clock($slot->start_minute) }}–{{ \App\Models\TvScheduleSlot::clock($slot->end_minute) }} · {{ $slot->playlist->name }}</span>
<form method="post" action="{{ route('adm.tvs.slots.destroy', [$tv->id, $slot->id]) }}">@csrf @method('delete')<input type="hidden" name="version" value="{{ $screen?->version ?? 0 }}"><button class="btn btn-link btn-sm text-danger p-0">Remover<span class="visually-hidden"> horário {{ \App\Models\TvScheduleSlot::clock($slot->start_minute) }}</span></button></form></li>@endforeach</ul>@endif
<form method="post" action="{{ route('adm.tvs.slots.store', $tv->id) }}" class="row g-2 align-items-end">@csrf<input type="hidden" name="version" value="{{ $screen?->version ?? 0 }}">
<div class="col-6 col-sm-3"><label class="form-label small" for="start-{{ $tv->id }}">De</label><input class="form-control form-control-sm" id="start-{{ $tv->id }}" name="start" placeholder="11:30" pattern="\d{2}:\d{2}" required></div>
<div class="col-6 col-sm-3"><label class="form-label small" for="end-{{ $tv->id }}">Até</label><input class="form-control form-control-sm" id="end-{{ $tv->id }}" name="end" placeholder="15:00" pattern="\d{2}:\d{2}" required></div>
<div class="col-sm-6"><label class="form-label small" for="slot-playlist-{{ $tv->id }}">Playlist</label><select class="form-select form-select-sm" id="slot-playlist-{{ $tv->id }}" name="playlist_id" required><option value="">Escolha…</option>@foreach($playlists as $playlist)<option value="{{ $playlist->id }}">{{ $playlist->name }}</option>@endforeach</select></div>
<div class="col-12"><button class="btn btn-outline-dark btn-sm">Acrescentar horário</button></div></form>
</div></div>
</article>
@empty
<div class="list-panel text-center text-secondary py-5">Ainda não há TVs. Crie um dispositivo do tipo «TV» em Dispositivos, ative-o e emita a credencial.</div>
@endforelse
</section>

<section aria-labelledby="playlists-title">
<h2 class="h5" id="playlists-title">Playlists</h2>
<p class="small text-secondary">Uma playlist pode servir as duas TVs. Alterar uma playlist não muda nenhuma TV até se publicar nela outra vez.</p>
<div class="table-responsive list-panel mb-3"><table class="table align-middle mb-0"><thead><tr><th>Playlist</th><th>Itens</th><th><span class="visually-hidden">Ações</span></th></tr></thead><tbody>
@forelse($playlists as $playlist)<tr><td class="fw-semibold">{{ $playlist->name }}</td><td>{{ $playlist->items_count }}</td><td class="text-end"><a class="btn btn-outline-dark btn-sm" href="{{ route('adm.tvs.playlists.show', $playlist->id) }}">Editar<span class="visually-hidden"> {{ $playlist->name }}</span></a></td></tr>
@empty<tr><td colspan="3" class="text-center text-secondary py-4">Ainda não há playlists.</td></tr>@endforelse
</tbody></table></div>
<form method="post" action="{{ route('adm.tvs.playlists.store') }}" class="row g-2 align-items-end" style="max-width:520px">@csrf
<div class="col-8"><label class="form-label small" for="playlist-name">Nova playlist</label><input class="form-control form-control-sm" id="playlist-name" name="name" maxlength="80" required placeholder="Ex.: Almoço"></div>
<div class="col-4"><button class="btn btn-dark btn-sm w-100">Criar</button></div></form>
</section>
@endsection
