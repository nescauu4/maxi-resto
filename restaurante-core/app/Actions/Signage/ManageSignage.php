<?php

namespace App\Actions\Signage;

use App\Models\Category;
use App\Models\Device;
use App\Models\TvMedia;
use App\Models\TvPlaylist;
use App\Models\TvPlaylistItem;
use App\Models\TvPublication;
use App\Models\TvScheduleSlot;
use App\Models\TvScreen;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * DEV-B in the ADM: the library of images and videos, playlists, each TV's default playlist and daily slots, and
 * publication. Nothing here reaches a TV until it is published to it, and a publication is always complete (RN-23).
 */
final class ManageSignage
{
    public const MAX_ITEMS = 50;

    public const MAX_SLOTS = 12;

    public function upload(User $actor, array $data): TvMedia
    {
        $valid = Validator::make($data, ['title' => ['required', 'string', 'max:120'], 'file' => ['required']],
            ['file.required' => 'Escolha o ficheiro a carregar.'], ['title' => 'título'])->validate();
        $file = $valid['file'];
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            throw ValidationException::withMessages(['file' => 'O ficheiro não chegou completo ao servidor. Se for grande, confirme o limite de carregamento do PHP (upload_max_filesize e post_max_size).']);
        }
        // The type comes from the file's content, never from its name or what the browser says it is.
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        $kind = TvMedia::TYPES[$mime] ?? null;
        if (! $kind) {
            throw ValidationException::withMessages(['file' => 'Tipo de ficheiro não aceite. Use imagens JPG, PNG ou WebP e vídeos MP4 ou WebM.']);
        }
        $limit = (int) config($kind['type'] === 'image' ? 'restaurant.tv_image_max_mb' : 'restaurant.tv_video_max_mb');
        if ($file->getSize() > $limit * 1024 * 1024) {
            throw ValidationException::withMessages(['file' => ($kind['type'] === 'image' ? 'A imagem' : 'O vídeo').' tem mais de '.$limit.' MB.']);
        }
        $dimensions = null;
        if ($kind['type'] === 'image') {
            $dimensions = @getimagesize($file->getRealPath());
            if (! $dimensions || $dimensions[0] < 1 || $dimensions[1] < 1 || $dimensions[0] > 8000 || $dimensions[1] > 8000) {
                throw ValidationException::withMessages(['file' => 'A imagem não pôde ser lida ou tem mais de 8000 píxeis de lado.']);
            }
        }
        $checksum = hash_file('sha256', $file->getRealPath());
        $this->authorize($actor);
        $duplicate = fn (TvMedia $existing) => ValidationException::withMessages(['file' => 'Este ficheiro já está na biblioteca como «'.$existing->title.'».']);
        $existing = TvMedia::where('establishment_id', $actor->establishment_id)->where('checksum', $checksum)->first();
        if ($existing) {
            throw $duplicate($existing);
        }
        // Named by its checksum outside the public folder: never executed, never guessed, served only through the TV routes.
        // Copied before any transaction, so a large video never holds a database lock.
        Storage::disk('local')->putFileAs('tv', $file, $checksum.'.'.$kind['extension']);
        try {
            return DB::transaction(function () use ($actor, $valid, $file, $mime, $kind, $dimensions, $checksum) {
                $media = TvMedia::create(['establishment_id' => $actor->establishment_id, 'title' => trim($valid['title']), 'type' => $kind['type'],
                    'mime' => $mime, 'extension' => $kind['extension'], 'checksum' => $checksum, 'size' => $file->getSize(),
                    'width' => $dimensions[0] ?? null, 'height' => $dimensions[1] ?? null, 'created_by' => $actor->id]);
                Audit::entity($actor, 'tv.media.uploaded', 'tv_media', $media->id, [], $media->only(['title', 'type', 'checksum']), 'Conteúdo carregado para as TVs.');

                return $media;
            });
        } catch (UniqueConstraintViolationException) {
            throw $duplicate(TvMedia::where('establishment_id', $actor->establishment_id)->where('checksum', $checksum)->firstOrFail());
        }
    }

    public function setMediaActive(User $actor, int $mediaId, bool $active): TvMedia
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $mediaId, $active) {
            $media = TvMedia::where('establishment_id', $actor->establishment_id)->lockForUpdate()->findOrFail($mediaId);
            $before = $media->only(['title', 'active']);
            $media->update(['active' => $active]);
            Audit::entity($actor, $active ? 'tv.media.activated' : 'tv.media.deactivated', 'tv_media', $media->id, $before, $media->only(['title', 'active']),
                $active ? 'Conteúdo reativado.' : 'Conteúdo desativado: deixa de entrar em novas publicações.');

            return $media;
        });
    }

    public function createPlaylist(User $actor, array $data): TvPlaylist
    {
        $this->authorize($actor);
        $valid = Validator::make(['name' => trim((string) ($data['name'] ?? ''))], ['name' => ['required', 'string', 'max:80',
            Rule::unique('tv_playlists', 'name')->where('establishment_id', $actor->establishment_id)]], [], ['name' => 'nome'])->validate();
        try {
            return DB::transaction(function () use ($actor, $valid) {
                $playlist = TvPlaylist::create($valid + ['establishment_id' => $actor->establishment_id, 'updated_by' => $actor->id]);
                Audit::entity($actor, 'tv.playlist.created', 'tv_playlists', $playlist->id, [], $playlist->only(['name']), 'Playlist criada.');

                return $playlist;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já existe uma playlist com este nome.']);
        }
    }

    public function addItem(User $actor, int $playlistId, array $data): TvPlaylistItem
    {
        return $this->playlist($actor, $playlistId, $data, function (TvPlaylist $playlist) use ($actor, $data) {
            abort_if(TvPlaylistItem::where('playlist_id', $playlist->id)->count() >= self::MAX_ITEMS, 422, 'Uma playlist tem no máximo '.self::MAX_ITEMS.' itens.');
            $valid = Validator::make($data, [
                'type' => ['required', Rule::in(array_keys(TvPlaylistItem::TYPES))],
                'media_id' => ['nullable', 'integer'], 'category_id' => ['nullable', 'integer'],
                'title' => ['nullable', 'string', 'max:80'], 'duration_seconds' => ['nullable', 'integer'],
            ], [], ['duration_seconds' => 'duração'])->validate();
            $item = new TvPlaylistItem(['establishment_id' => $actor->establishment_id, 'playlist_id' => $playlist->id, 'type' => $valid['type'],
                'position' => (int) TvPlaylistItem::where('playlist_id', $playlist->id)->max('position') + 1]);
            if ($valid['type'] === 'menu') {
                if ($valid['category_id'] ?? null) {
                    Category::where('establishment_id', $actor->establishment_id)->where('active', true)->findOr($valid['category_id'],
                        fn () => throw ValidationException::withMessages(['category_id' => 'Escolha uma categoria ativa.']));
                }
                $item->fill(['category_id' => $valid['category_id'] ?? null, 'title' => self::text($valid['title'] ?? null)]);
            } else {
                $media = TvMedia::where('establishment_id', $actor->establishment_id)->where('type', $valid['type'])->where('active', true)->find($valid['media_id'] ?? 0);
                if (! $media) {
                    throw ValidationException::withMessages(['media_id' => $valid['type'] === 'image' ? 'Escolha uma imagem ativa da biblioteca.' : 'Escolha um vídeo ativo da biblioteca.']);
                }
                $item->media_id = $media->id;
            }
            $item->duration_seconds = self::duration($valid['type'], $valid['duration_seconds'] ?? null);
            $item->save();

            return [$item, 'tv.playlist.item_added', $item->only(['type', 'position', 'duration_seconds'])];
        });
    }

    public function updateItem(User $actor, int $playlistId, int $itemId, array $data): TvPlaylistItem
    {
        return $this->playlist($actor, $playlistId, $data, function (TvPlaylist $playlist) use ($itemId, $data) {
            $item = $playlist->items()->findOrFail($itemId);
            $valid = Validator::make($data, ['title' => ['nullable', 'string', 'max:80'], 'duration_seconds' => ['nullable', 'integer']])->validate();
            $item->duration_seconds = self::duration($item->type, $valid['duration_seconds'] ?? null);
            if ($item->type === 'menu') {
                $item->title = self::text($valid['title'] ?? null);
            }
            $item->save();

            return [$item, 'tv.playlist.item_changed', $item->only(['type', 'position', 'duration_seconds'])];
        });
    }

    public function moveItem(User $actor, int $playlistId, int $itemId, string $direction, array $data): TvPlaylistItem
    {
        return $this->playlist($actor, $playlistId, $data, function (TvPlaylist $playlist) use ($itemId, $direction) {
            $items = $playlist->items()->get()->values();
            $index = $items->search(fn (TvPlaylistItem $item) => $item->id === $itemId);
            abort_if($index === false, 404);
            $other = $direction === 'up' ? $index - 1 : $index + 1;
            abort_unless(isset($items[$other]), 422, 'O item já está no '.($direction === 'up' ? 'início' : 'fim').' da playlist.');
            $order = $items->all();
            [$order[$index], $order[$other]] = [$order[$other], $order[$index]];
            foreach ($order as $position => $item) {
                $item->update(['position' => $position + 1]);
            }

            return [$order[$other], 'tv.playlist.item_moved', $order[$other]->only(['type', 'position'])];
        });
    }

    public function removeItem(User $actor, int $playlistId, int $itemId, array $data): TvPlaylistItem
    {
        return $this->playlist($actor, $playlistId, $data, function (TvPlaylist $playlist) use ($itemId) {
            $item = $playlist->items()->findOrFail($itemId);
            $item->delete();

            return [$item, 'tv.playlist.item_removed', $item->only(['type', 'position'])];
        });
    }

    /** Playlist the TV plays outside its daily slots. */
    public function configure(User $actor, int $deviceId, array $data): TvScreen
    {
        return $this->screen($actor, $deviceId, $data, function (TvScreen $screen) use ($actor, $data) {
            $playlist = TvPlaylist::where('establishment_id', $actor->establishment_id)->find((int) ($data['default_playlist_id'] ?? 0));
            if (! $playlist) {
                throw ValidationException::withMessages(['default_playlist_id' => 'Escolha uma playlist.']);
            }
            $screen->default_playlist_id = $playlist->id;

            return ['tv.screen.configured', ['default_playlist' => $playlist->name]];
        });
    }

    /** Daily slot in local time; overlapping slots on the same TV are refused rather than given a hidden priority. */
    public function addSlot(User $actor, int $deviceId, array $data): TvScreen
    {
        return $this->screen($actor, $deviceId, $data, function (TvScreen $screen) use ($actor, $data) {
            $valid = Validator::make($data, ['playlist_id' => ['required', 'integer'], 'start' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
                'end' => ['required', 'regex:/^(([01]\d|2[0-3]):[0-5]\d|24:00)$/']],
                ['start.regex' => 'Indique a hora de início como 11:30.', 'end.regex' => 'Indique a hora de fim como 15:00 (24:00 para a meia-noite).'])->validate();
            $playlist = TvPlaylist::where('establishment_id', $actor->establishment_id)->find($valid['playlist_id']);
            if (! $playlist) {
                throw ValidationException::withMessages(['playlist_id' => 'Escolha uma playlist.']);
            }
            [$start, $end] = [self::minute($valid['start']), self::minute($valid['end'])];
            if ($end <= $start) {
                throw ValidationException::withMessages(['end' => 'O fim tem de ser depois do início. Para passar a meia-noite, crie dois horários (até 24:00 e a partir de 00:00).']);
            }
            $slots = TvScheduleSlot::where('device_id', $screen->device_id);
            abort_if($slots->count() >= self::MAX_SLOTS, 422, 'Cada TV tem no máximo '.self::MAX_SLOTS.' horários.');
            $overlap = (clone $slots)->where('start_minute', '<', $end)->where('end_minute', '>', $start)->with('playlist')->first();
            if ($overlap) {
                throw ValidationException::withMessages(['start' => 'Este horário sobrepõe-se a '.TvScheduleSlot::clock($overlap->start_minute).'–'
                    .TvScheduleSlot::clock($overlap->end_minute).' («'.$overlap->playlist->name.'»). Remova-o ou escolha outras horas.']);
            }
            TvScheduleSlot::create(['establishment_id' => $actor->establishment_id, 'device_id' => $screen->device_id, 'playlist_id' => $playlist->id,
                'start_minute' => $start, 'end_minute' => $end]);

            return ['tv.screen.slot_added', ['playlist' => $playlist->name, 'start' => $valid['start'], 'end' => $valid['end']]];
        });
    }

    public function removeSlot(User $actor, int $deviceId, int $slotId, array $data): TvScreen
    {
        return $this->screen($actor, $deviceId, $data, function (TvScreen $screen) use ($slotId) {
            $slot = TvScheduleSlot::where('device_id', $screen->device_id)->with('playlist')->findOrFail($slotId);
            $slot->delete();

            return ['tv.screen.slot_removed', ['playlist' => $slot->playlist->name, 'start' => TvScheduleSlot::clock($slot->start_minute), 'end' => TvScheduleSlot::clock($slot->end_minute)]];
        });
    }

    /**
     * Freezes what the administrator previewed (same checksum) as the TV's new publication, only when every playlist
     * has content and every file is on the server intact. The previous publication is replaced as a whole.
     */
    public function publish(User $actor, int $deviceId, array $data): TvPublication
    {
        $this->authorize($actor);
        $expected = $data['checksum'] ?? null;
        // Reading every file to check it can take seconds with videos: done before taking any lock.
        $verified = Signage::draft($this->tv($actor, $deviceId), verifyFiles: true);
        $this->checkDraft($verified, $expected);

        return DB::transaction(function () use ($actor, $deviceId, $expected) {
            $tv = Device::where('establishment_id', $actor->establishment_id)->where('kind', 'TV')->lockForUpdate()->findOrFail($deviceId);
            abort_unless($tv->active, 422, 'Ative a TV em Dispositivos antes de publicar.');
            // Same checksum as the verified draft: the same files, so they need not be read again under the lock.
            $draft = Signage::draft($tv);
            $this->checkDraft($draft, $expected);
            $current = Signage::current($tv);
            abort_if($current && $current->checksum === $draft['checksum'], 422, 'A TV já tem esta publicação. Não há alterações por publicar.');
            $current?->update(['state' => 'replaced', 'replaced_at' => now()]);
            $publication = TvPublication::create(['establishment_id' => $actor->establishment_id, 'device_id' => $tv->id,
                'number' => (int) TvPublication::where('device_id', $tv->id)->max('number') + 1, 'manifest' => Signage::encode($draft['manifest']),
                'checksum' => $draft['checksum'], 'published_by' => $actor->id, 'published_at' => now()]);
            Audit::entity($actor, 'tv.published', 'devices', $tv->id, $current ? ['number' => $current->number, 'checksum' => $current->checksum] : [],
                ['number' => $publication->number, 'checksum' => $publication->checksum], 'Publicação completa na TV '.$tv->code.'.');

            return $publication;
        });
    }

    /**
     * @param  array{checksum: string, problems: list<string>}  $draft
     */
    private function checkDraft(array $draft, mixed $expected): void
    {
        abort_if($expected !== $draft['checksum'], 409, 'O conteúdo desta TV mudou desde que abriu a página. Recarregue e confirme antes de publicar.');
        if ($draft['problems'] !== []) {
            throw ValidationException::withMessages(['publish' => $draft['problems']]);
        }
    }

    public static function minute(string $clock): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $clock));

        return $hours * 60 + $minutes;
    }

    /** Images and menus stay on screen for a set time; a video without one plays to the end. */
    private static function duration(string $type, mixed $value): ?int
    {
        if ($type === 'video' && ($value === null || $value === '')) {
            return null;
        }
        [$min, $max, $default] = match ($type) {
            'image' => [3, 600, 10], 'menu' => [5, 600, 20], default => [3, 3600, null],
        };
        $seconds = $value === null || $value === '' ? $default : (int) $value;
        if ($seconds < $min || $seconds > $max) {
            throw ValidationException::withMessages(['duration_seconds' => 'A duração tem de estar entre '.$min.' e '.$max.' segundos.']);
        }

        return $seconds;
    }

    private static function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function tv(User $actor, int $deviceId): Device
    {
        return Device::where('establishment_id', $actor->establishment_id)->where('kind', 'TV')->findOrFail($deviceId);
    }

    /**
     * @param  callable(TvPlaylist): array{0: TvPlaylistItem, 1: string, 2: array<string, mixed>}  $change
     */
    private function playlist(User $actor, int $playlistId, array $data, callable $change): TvPlaylistItem
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $playlistId, $data, $change) {
            $playlist = TvPlaylist::where('establishment_id', $actor->establishment_id)->lockForUpdate()->findOrFail($playlistId);
            abort_if((int) ($data['version'] ?? -1) !== $playlist->version, 409, 'Esta playlist foi alterada por outra pessoa. Recarregue a página.');
            [$item, $action, $after] = $change($playlist);
            $playlist->update(['version' => $playlist->version + 1, 'updated_by' => $actor->id]);
            Audit::entity($actor, $action, 'tv_playlists', $playlist->id, [], $after + ['playlist' => $playlist->name], 'Playlist alterada; as TVs só a recebem quando for publicada.');

            return $item;
        });
    }

    /**
     * @param  callable(TvScreen): array{0: string, 1: array<string, mixed>}  $change
     */
    private function screen(User $actor, int $deviceId, array $data, callable $change): TvScreen
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $deviceId, $data, $change) {
            $tv = Device::where('establishment_id', $actor->establishment_id)->where('kind', 'TV')->lockForUpdate()->findOrFail($deviceId);
            TvScreen::firstOrCreate(['device_id' => $tv->id], ['establishment_id' => $actor->establishment_id, 'version' => 0]);
            $screen = TvScreen::where('device_id', $tv->id)->lockForUpdate()->firstOrFail();
            abort_if((int) ($data['version'] ?? -1) !== (int) $screen->version, 409, 'A programação desta TV foi alterada por outra pessoa. Recarregue a página.');
            [$action, $after] = $change($screen);
            $screen->version = $screen->version + 1;
            $screen->updated_by = $actor->id;
            $screen->save();
            Audit::entity($actor, $action, 'devices', $tv->id, [], $after, 'Programação da TV '.$tv->code.' alterada; só chega à TV quando for publicada.');

            return $screen;
        });
    }

    /**
     * Signage locks only its own rows (the TV, the playlist, the file), never the establishment row that every sale and
     * kitchen dispatch takes: changing TV content must not hold up the POS (doc 07, D-15).
     */
    private function authorize(User $actor): void
    {
        abort_unless($actor->fresh()->hasPermission('signage.manage'), 403);
    }
}
