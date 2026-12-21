<?php

namespace App\Http\Controllers\Tv;

use App\Actions\Signage\Signage;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\Establishment;
use App\Models\TvMedia;
use App\Models\TvPublication;
use App\Models\TvScreen;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * DEV-B: the TV player. Activated once with the TV's own credential (kept in an encrypted, HTTP-only cookie); it never
 * uses a user account, so a TV credential opens nothing but its manifest and its files (TS-55).
 */
class PlayerController extends Controller
{
    public function start(Request $request): View|RedirectResponse
    {
        if (Signage::player($request)) {
            return redirect()->route('tv.player');
        }

        return view('tv.activate', ['revoked' => $request->hasCookie(Signage::COOKIE)]);
    }

    public function activate(Request $request): RedirectResponse
    {
        $data = $request->validate(['tv_secret' => ['required', 'string', 'size:64']], ['tv_secret.size' => 'A credencial da TV tem 64 caracteres.']);
        $device = Device::where('kind', 'TV')->where('active', true)->where('credential_hash', hash('sha256', $data['tv_secret']))
            ->whereIn('establishment_id', Establishment::where('active', true)->select('id'))->first();
        if (! $device) {
            return back()->withErrors(['tv_secret' => 'A credencial não corresponde a uma TV ativa. Emita uma nova em ADM › Dispositivos.']);
        }
        Audit::record(null, 'tv.player.activated', context: ['source' => $device->code], establishmentId: $device->establishment_id);
        Cookie::queue(Cookie::make(Signage::COOKIE, $data['tv_secret'], 60 * 24 * 365 * 5, '/tv', null, $request->isSecure(), true, false, 'lax'));

        return redirect()->route('tv.player');
    }

    public function player(Request $request): View|RedirectResponse
    {
        $tv = Signage::player($request);
        if (! $tv) {
            return redirect()->route('tv.start');
        }

        return view('tv.player', ['tv' => $tv, 'preview' => false, 'manifestUrl' => route('tv.manifest', [], false), 'mediaUrl' => '/tv/media/']);
    }

    /**
     * The TV's current publication, with today's menu when it shows one. Each request is the TV's signal: what it says
     * it plays (a, m) and its last error (e) are shown in the ADM.
     */
    public function manifest(Request $request): JsonResponse
    {
        $tv = Signage::player($request);
        if (! $tv) {
            return response()->json(['error' => 'revoked'], 401)->header('Cache-Control', 'no-store');
        }
        $screen = TvScreen::firstOrCreate(['device_id' => $tv->id], ['establishment_id' => $tv->establishment_id, 'version' => 0]);
        $acknowledged = filter_var($request->query('a'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $menu = $request->query('m');
        $error = trim((string) $request->query('e', ''));
        $screen->forceFill(['last_seen_at' => now(), 'last_error' => $error === '' ? null : mb_substr($error, 0, 200)]
            + ($acknowledged ? ['acknowledged_number' => $acknowledged, 'acknowledged_at' => now(),
                'acknowledged_menu' => is_string($menu) && preg_match('/^[a-f0-9]{16}$/', $menu) ? $menu : null] : []))->save();
        $publication = Signage::current($tv);
        $manifest = $publication?->data();

        return response()->json([
            'device' => $tv->code,
            'publication' => $publication ? ['number' => $publication->number, 'checksum' => $publication->checksum] + $manifest : null,
            'menu' => ($manifest['menu'] ?? false) ? Signage::menu($tv->establishment_id) : null,
            'server_time' => now()->getTimestampMs(),
            'utc_offset_minutes' => now()->setTimezone(config('restaurant.timezone'))->utcOffset(),
            'poll_seconds' => Signage::POLL_SECONDS,
            'menu_max_age_minutes' => (int) config('restaurant.tv_menu_max_age_minutes'),
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * A file of the TV's current publication, or of the one it last said it plays: a TV that has not managed to download
     * a new publication keeps playing the previous one whole, and without HTTPS it fetches those files again from here.
     */
    public function media(Request $request, string $checksum): BinaryFileResponse|JsonResponse
    {
        $tv = Signage::player($request);
        if (! $tv) {
            return response()->json(['error' => 'revoked'], 401);
        }
        $playing = TvScreen::where('device_id', $tv->id)->value('acknowledged_number');
        $assets = TvPublication::where('device_id', $tv->id)->where(fn ($query) => $query->where('state', 'published')->orWhere('number', $playing ?? 0))
            ->get()->flatMap(fn (TvPublication $publication) => $publication->data()['assets'])->pluck('checksum');
        abort_unless($assets->contains($checksum), 404);
        $media = TvMedia::where('establishment_id', $tv->establishment_id)->where('checksum', $checksum)->first();
        abort_unless(Signage::fileIntact($media), 404);

        return response()->file(Storage::disk('local')->path($media->path()), [
            'Content-Type' => $media->mime, 'Cache-Control' => 'private, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Scope /tv/: keeps the player page and the files of the publication in play for restarts without the server. */
    public function serviceWorker(): Response
    {
        $body = view('tv.sw')->render();

        return response($body)->header('Content-Type', 'text/javascript; charset=utf-8')->header('Cache-Control', 'no-store');
    }
}
