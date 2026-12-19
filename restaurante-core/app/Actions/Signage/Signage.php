<?php

namespace App\Actions\Signage;

use App\Models\Category;
use App\Models\Device;
use App\Models\Establishment;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\TvMedia;
use App\Models\TvPlaylist;
use App\Models\TvPlaylistItem;
use App\Models\TvPublication;
use App\Models\TvScheduleSlot;
use App\Models\TvScreen;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * DEV-B: what a TV is given. The manifest is built from the TV's default playlist and daily slots and is frozen at
 * publication (RN-23); the menu screens take today's prices from the common catalogue every time the TV asks.
 */
final class Signage
{
    public const COOKIE = 'tv_player';

    public const FORMAT = 1;

    /** Seconds between the player's requests for its manifest. */
    public const POLL_SECONDS = 30;

    /** The TV this player was activated with; null when the credential is missing, revoked or for another kind. */
    public static function player(Request $request): ?Device
    {
        $token = $request->cookie(self::COOKIE);
        if (! is_string($token) || strlen($token) !== 64) {
            return null;
        }

        return Device::where('credential_hash', hash('sha256', $token))->where('kind', 'TV')->where('active', true)
            ->whereIn('establishment_id', Establishment::where('active', true)->select('id'))->first();
    }

    public static function current(Device $tv): ?TvPublication
    {
        return TvPublication::where('device_id', $tv->id)->where('state', 'published')->first();
    }

    /**
     * Manifest the TV would receive if published now, with the reasons it cannot be published yet.
     *
     * @return array{manifest: array<string, mixed>, checksum: string, problems: list<string>}
     */
    public static function draft(Device $tv, bool $verifyFiles = false): array
    {
        $screen = TvScreen::where('device_id', $tv->id)->first();
        $problems = [];
        $assets = [];
        $default = $screen?->default_playlist_id ? TvPlaylist::with('items.media')->find($screen->default_playlist_id) : null;
        if (! $default) {
            $problems[] = 'Escolha a playlist que a TV passa fora dos horários.';
        }
        $manifest = ['format' => self::FORMAT, 'default' => $default ? ['playlist' => $default->name, 'items' => self::items($default, $problems, $assets)] : null, 'slots' => []];
        // A plain loop: the slots' files must be added to the same list of assets as the default playlist's.
        foreach (TvScheduleSlot::where('device_id', $tv->id)->with('playlist.items.media')->orderBy('start_minute')->get() as $slot) {
            $manifest['slots'][] = ['start' => $slot->start_minute, 'end' => $slot->end_minute, 'playlist' => $slot->playlist->name,
                'items' => self::items($slot->playlist, $problems, $assets)];
        }
        ksort($assets);
        $manifest['assets'] = array_values($assets);
        foreach ($assets as $asset) {
            $media = TvMedia::where('establishment_id', $tv->establishment_id)->where('checksum', $asset['checksum'])->first();
            if (! self::fileIntact($media, $verifyFiles)) {
                $problems[] = 'O ficheiro de «'.$media->title.'» está em falta ou incompleto no servidor. Volte a carregá-lo.';
            }
        }
        $manifest['menu'] = collect($manifest['slots'])->pluck('items')->push($manifest['default']['items'] ?? [])->flatten(1)->contains('type', 'menu');

        return ['manifest' => $manifest, 'checksum' => self::checksum($manifest), 'problems' => array_values(array_unique($problems))];
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    public static function encode(array $manifest): string
    {
        return json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    public static function checksum(array $manifest): string
    {
        return hash('sha256', self::encode($manifest));
    }

    /** The file exists with the recorded size; with $verify, its content still matches the checksum too. */
    public static function fileIntact(?TvMedia $media, bool $verify = false): bool
    {
        if (! $media || ! Storage::disk('local')->exists($media->path())) {
            return false;
        }
        $path = Storage::disk('local')->path($media->path());

        return filesize($path) === $media->size && (! $verify || hash_file('sha256', $path) === $media->checksum);
    }

    /**
     * Menu screens: active products sold at the POS with a price in force, by active category, as the QR menu shows
     * them. Kept for a few seconds so two TVs asking every 30 seconds do not reread the whole catalogue.
     *
     * @return array{hash: string, generated_at: string, categories: list<array{id: int, name: string, products: list<array{name: string, price: string}>}>}
     */
    public static function menu(int $establishment): array
    {
        return Cache::remember('tv-menu:'.$establishment, 15, function () use ($establishment) {
            $products = Product::where('establishment_id', $establishment)->where('active', true)->where('pos_enabled', true)
                ->whereIn('category_id', Category::where('establishment_id', $establishment)->where('active', true)->select('id'))
                ->orderBy('name')->get(['id', 'name', 'category_id']);
            $prices = ProductPrice::whereIn('product_id', $products->pluck('id'))->where('valid_from', '<=', now())
                ->where(fn ($query) => $query->whereNull('valid_to')->orWhere('valid_to', '>', now()))
                ->orderByDesc('version')->get(['product_id', 'unit_price'])->unique('product_id')->keyBy('product_id');
            $categories = Category::where('establishment_id', $establishment)->where('active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn (Category $category) => ['id' => $category->id, 'name' => $category->name,
                    'products' => $products->where('category_id', $category->id)->filter(fn (Product $product) => $prices->has($product->id))
                        ->map(fn (Product $product) => ['name' => $product->name, 'price' => Money::unitDisplay($prices[$product->id]->unit_price).' MZN'])->values()->all()])
                ->filter(fn (array $category) => $category['products'] !== [])->values()->all();

            return ['hash' => substr(hash('sha256', self::encode($categories)), 0, 16), 'generated_at' => now()->toIso8601String(), 'categories' => $categories];
        });
    }

    /**
     * @param  list<string>  $problems
     * @param  array<string, array<string, mixed>>  $assets
     * @return list<array<string, mixed>>
     */
    private static function items(TvPlaylist $playlist, array &$problems, array &$assets): array
    {
        if ($playlist->items->isEmpty()) {
            $problems[] = 'A playlist «'.$playlist->name.'» está vazia.';
        }

        return $playlist->items->map(function (TvPlaylistItem $item) use ($playlist, &$problems, &$assets) {
            if ($item->type === 'menu') {
                return ['type' => 'menu', 'title' => $item->title, 'category' => $item->category_id, 'duration' => $item->duration_seconds];
            }
            $media = $item->media;
            if (! $media->active) {
                $problems[] = '«'.$media->title.'» foi desativado mas continua na playlist «'.$playlist->name.'».';
            }
            $assets[$media->checksum] = ['checksum' => $media->checksum, 'type' => $media->type, 'mime' => $media->mime, 'size' => $media->size];

            return ['type' => $media->type, 'asset' => $media->checksum, 'duration' => $item->duration_seconds];
        })->all();
    }
}
