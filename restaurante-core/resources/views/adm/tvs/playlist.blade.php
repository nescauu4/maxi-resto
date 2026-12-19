@extends('adm.layout')
@section('heading', 'Playlist «'.$playlist->name.'»')
@section('description', 'Os itens passam pela ordem da lista e recomeçam no fim. As alterações só chegam a uma TV quando se publica nela.')
@section('actions')<a class="btn btn-outline-dark" href="{{ route('adm.tvs.index') }}">Voltar às TVs</a>@endsection
@section('adm-content')
<p class="small text-secondary">@if($usedBy->isEmpty())Ainda nenhuma TV usa esta playlist.@else Usada por: {{ $usedBy->map(fn ($tv) => $tv->code.' · '.$tv->name)->join(', ') }}. Publique nessas TVs depois de alterar.@endif</p>
<div class="table-responsive list-panel mb-4"><table class="table align-middle mb-0"><thead><tr><th>#</th><th>Item</th><th>Duração</th><th><span class="visually-hidden">Ações</span></th></tr></thead><tbody>
@forelse($playlist->items as $item)
<tr data-item="{{ $item->id }}"><td>{{ $loop->iteration }}</td>
<td><span class="fw-semibold">{{ \App\Models\TvPlaylistItem::TYPES[$item->type] }}</span>:
@if($item->type === 'menu'){{ $item->title ?: 'Menu' }} · {{ $item->category?->name ?? 'todas as categorias' }}
@else{{ $item->media->title }}@unless($item->media->active) <span class="status-pill">Desativado: retire-o antes de publicar</span>@endunless @endif</td>
<td>{{ $item->duration_seconds ? $item->duration_seconds.' s' : 'Até ao fim do vídeo' }}</td>
<td class="text-end text-nowrap">
@foreach(['up' => '↑', 'down' => '↓'] as $direction => $arrow)
<form method="post" action="{{ route('adm.tvs.items.move', [$playlist->id, $item->id, $direction]) }}" class="d-inline">@csrf<input type="hidden" name="version" value="{{ $playlist->version }}">
<button class="btn btn-outline-dark btn-sm" @disabled(($direction === 'up' && $loop->parent->first) || ($direction === 'down' && $loop->parent->last)) aria-label="{{ $direction === 'up' ? 'Subir' : 'Descer' }} item {{ $loop->parent->iteration }}">{{ $arrow }}</button></form>
@endforeach
<details class="d-inline-block text-start"><summary class="btn btn-outline-dark btn-sm">Alterar</summary>
<form method="post" action="{{ route('adm.tvs.items.update', [$playlist->id, $item->id]) }}" class="mt-2" style="min-width:220px">@csrf @method('put')<input type="hidden" name="version" value="{{ $playlist->version }}">
@if($item->type === 'menu')<label class="form-label small" for="title-{{ $item->id }}">Título no ecrã</label><input class="form-control form-control-sm mb-2" id="title-{{ $item->id }}" name="title" maxlength="80" value="{{ $item->title }}">@endif
<label class="form-label small" for="duration-{{ $item->id }}">Duração (segundos){{ $item->type === 'video' ? ', vazio = até ao fim' : '' }}</label>
<input class="form-control form-control-sm mb-2" type="number" id="duration-{{ $item->id }}" name="duration_seconds" value="{{ $item->duration_seconds }}" min="3" max="3600">
<button class="btn btn-dark btn-sm">Guardar</button></form></details>
<form method="post" action="{{ route('adm.tvs.items.destroy', [$playlist->id, $item->id]) }}" class="d-inline">@csrf @method('delete')<input type="hidden" name="version" value="{{ $playlist->version }}"><button class="btn btn-outline-danger btn-sm">Retirar<span class="visually-hidden"> item {{ $loop->iteration }}</span></button></form>
</td></tr>
@empty<tr><td colspan="4" class="text-center text-secondary py-5">A playlist está vazia. Acrescente o primeiro item abaixo.</td></tr>@endforelse
</tbody></table></div>

<section class="workspace-card" aria-labelledby="add-title" style="max-width:760px">
<h2 class="h5" id="add-title">Acrescentar item</h2>
<div class="row g-4">
<form method="post" action="{{ route('adm.tvs.items.store', $playlist->id) }}" class="col-md-6">@csrf<input type="hidden" name="version" value="{{ $playlist->version }}"><input type="hidden" name="type" value="image">
<h3 class="h6">Imagem</h3>
@if($images->isEmpty())<p class="small text-secondary">Sem imagens ativas. <a href="{{ route('adm.tvs.media') }}">Carregar</a></p>@else
<label class="form-label small" for="image">Imagem</label><select class="form-select form-select-sm mb-2" id="image" name="media_id" required>@foreach($images as $media)<option value="{{ $media->id }}">{{ $media->title }}</option>@endforeach</select>
<label class="form-label small" for="image-duration">Segundos no ecrã</label><input class="form-control form-control-sm mb-2" type="number" id="image-duration" name="duration_seconds" value="10" min="3" max="600" required>
<button class="btn btn-dark btn-sm">Acrescentar imagem</button>@endif</form>
<form method="post" action="{{ route('adm.tvs.items.store', $playlist->id) }}" class="col-md-6">@csrf<input type="hidden" name="version" value="{{ $playlist->version }}"><input type="hidden" name="type" value="video">
<h3 class="h6">Vídeo</h3>
@if($videos->isEmpty())<p class="small text-secondary">Sem vídeos ativos. <a href="{{ route('adm.tvs.media') }}">Carregar</a></p>@else
<label class="form-label small" for="video">Vídeo</label><select class="form-select form-select-sm mb-2" id="video" name="media_id" required>@foreach($videos as $media)<option value="{{ $media->id }}">{{ $media->title }}</option>@endforeach</select>
<label class="form-label small" for="video-duration">Segundos no ecrã (vazio = até ao fim)</label><input class="form-control form-control-sm mb-2" type="number" id="video-duration" name="duration_seconds" min="3" max="3600">
<button class="btn btn-dark btn-sm">Acrescentar vídeo</button>@endif</form>
<form method="post" action="{{ route('adm.tvs.items.store', $playlist->id) }}" class="col-md-6">@csrf<input type="hidden" name="version" value="{{ $playlist->version }}"><input type="hidden" name="type" value="menu">
<h3 class="h6">Menu de preços</h3>
<p class="small text-secondary">Produtos ativos à venda no POS com preço em vigor, do catálogo comum. Os preços atualizam-se sozinhos; se a TV ficar sem servidor mais de {{ intdiv((int) config('restaurant.tv_menu_max_age_minutes'), 60) }} h, deixa de mostrar o menu.</p>
<label class="form-label small" for="menu-category">Categoria</label><select class="form-select form-select-sm mb-2" id="menu-category" name="category_id"><option value="">Todas</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select>
<label class="form-label small" for="menu-title">Título no ecrã (opcional)</label><input class="form-control form-control-sm mb-2" id="menu-title" name="title" maxlength="80">
<label class="form-label small" for="menu-duration">Segundos no ecrã</label><input class="form-control form-control-sm mb-2" type="number" id="menu-duration" name="duration_seconds" value="20" min="5" max="600" required>
<button class="btn btn-dark btn-sm">Acrescentar menu</button></form>
</div></section>
@endsection
