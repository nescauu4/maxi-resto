@extends('adm.layout')
@section('heading', 'Imagens e vídeos das TVs')
@section('description', 'Biblioteca de conteúdos. O tipo real de cada ficheiro é verificado ao carregar; os ficheiros ficam fora da pasta pública e só as TVs com a publicação os recebem.')
@section('actions')<a class="btn btn-outline-dark" href="{{ route('adm.tvs.index') }}">Voltar às TVs</a>@endsection
@section('adm-content')
<section class="workspace-card mb-4" aria-labelledby="upload-title" style="max-width:720px">
<h2 class="h5" id="upload-title">Carregar</h2>
<p class="small text-secondary">Imagens JPG, PNG ou WebP até {{ $limits['image'] }} MB; vídeos MP4 (H.264) ou WebM até {{ $limits['video'] }} MB, sem som. Use a resolução das TVs (proposta: 1920×1080). Não use imagens com dados pessoais de clientes.
Este servidor aceita ficheiros até {{ $php['upload'] }} (limite do PHP).</p>
<form method="post" action="{{ route('adm.tvs.media.upload') }}" enctype="multipart/form-data" class="row g-2 align-items-end">@csrf
<div class="col-md-5"><label class="form-label small" for="media-title">Título</label><input class="form-control form-control-sm" id="media-title" name="title" maxlength="120" required value="{{ old('title') }}"></div>
<div class="col-md-5"><label class="form-label small" for="media-file">Ficheiro</label><input class="form-control form-control-sm" type="file" id="media-file" name="file" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm" required></div>
<div class="col-md-2"><button class="btn btn-dark btn-sm w-100">Carregar</button></div></form>
</section>

<div class="table-responsive list-panel"><table class="table align-middle mb-0"><thead><tr><th>Conteúdo</th><th>Tipo</th><th>Tamanho</th><th><span class="visually-hidden">Ações</span></th></tr></thead><tbody>
@forelse($media as $item)
<tr data-media="{{ $item->id }}"><td>
<div class="d-flex align-items-center gap-3">
@if($item->type === 'image')<img src="{{ route('adm.tvs.media.file', $item->id) }}" alt="" width="96" height="54" style="object-fit:contain;background:#111;border-radius:4px" loading="lazy">
@else<video src="{{ route('adm.tvs.media.file', $item->id) }}" width="96" height="54" muted preload="metadata" style="background:#111;border-radius:4px"></video>@endif
<div><span class="fw-semibold">{{ $item->title }}</span>@unless($item->active) <span class="status-pill">Desativado</span>@endunless
<span class="d-block small text-secondary">{{ $item->created_at->timezone(config('restaurant.timezone'))->format('d/m/Y H:i') }} · {{ $item->creator->name }}</span></div></div></td>
<td>{{ $item->type === 'image' ? 'Imagem' : 'Vídeo' }}@if($item->width) <span class="small text-secondary">{{ $item->width }}×{{ $item->height }}</span>@endif</td>
<td>{{ number_format($item->size / 1048576, 1, ',', ' ') }} MB</td>
<td class="text-end"><a class="btn btn-outline-dark btn-sm" href="{{ route('adm.tvs.media.file', $item->id) }}" target="_blank" rel="noopener">Ver</a>
<form method="post" action="{{ route('adm.tvs.media.state', $item->id) }}" class="d-inline">@csrf @method('put')<input type="hidden" name="active" value="{{ $item->active ? 0 : 1 }}">
<button class="btn btn-outline-{{ $item->active ? 'danger' : 'dark' }} btn-sm">{{ $item->active ? 'Desativar' : 'Reativar' }}</button></form></td></tr>
@empty<tr><td colspan="4" class="text-center text-secondary py-5">A biblioteca está vazia. Carregue a primeira imagem ou vídeo.</td></tr>@endforelse
</tbody></table></div>
@endsection
