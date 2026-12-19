<?php

namespace App\Http\Controllers\Adm;

use App\Actions\Signage\ManageSignage;
use App\Actions\Signage\Signage;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Device;
use App\Models\TvMedia;
use App\Models\TvPlaylist;
use App\Models\TvPublication;
use App\Models\TvScheduleSlot;
use App\Models\TvScreen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** DEV-B (ADM-05): content library, playlists, each TV's programme, preview and publication. */
class SignageController extends Controller
{
    public function __construct(private ManageSignage $signage) {}

    public function index(Request $request): View
    {
        $establishment = $request->user()->establishment_id;
        $tvs = Device::where('establishment_id', $establishment)->where('kind', 'TV')->orderBy('code')->get();
        $screens = TvScreen::whereIn('device_id', $tvs->pluck('id'))->get()->keyBy('device_id');
        $publications = TvPublication::whereIn('device_id', $tvs->pluck('id'))->where('state', 'published')->with('publisher')->get()->keyBy('device_id');

        return view('adm.tvs.index', [
            'tvs' => $tvs, 'screens' => $screens, 'publications' => $publications,
            'drafts' => $tvs->mapWithKeys(fn (Device $tv) => [$tv->id => Signage::draft($tv)]),
            'slots' => TvScheduleSlot::whereIn('device_id', $tvs->pluck('id'))->with('playlist')->orderBy('start_minute')->get()->groupBy('device_id'),
            'playlists' => TvPlaylist::where('establishment_id', $establishment)->withCount('items')->orderBy('name')->get(),
        ]);
    }

    public function media(Request $request): View
    {
        return view('adm.tvs.media', [
            'media' => TvMedia::where('establishment_id', $request->user()->establishment_id)->with('creator')->orderByDesc('active')->latest('id')->get(),
            'limits' => ['image' => (int) config('restaurant.tv_image_max_mb'), 'video' => (int) config('restaurant.tv_video_max_mb')],
            'php' => ['upload' => ini_get('upload_max_filesize'), 'post' => ini_get('post_max_size')],
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $media = $this->signage->upload($request->user(), ['title' => $request->input('title'), 'file' => $request->file('file')]);

        return redirect()->route('adm.tvs.media')->with('status', '«'.$media->title.'» carregado. Junte-o a uma playlist e publique para o ver nas TVs.');
    }

    /** Administrator's preview of a library file (images, videos), never offered to the TVs through this route. */
    public function file(Request $request, int $id): BinaryFileResponse
    {
        $media = TvMedia::where('establishment_id', $request->user()->establishment_id)->findOrFail($id);
        abort_unless(Signage::fileIntact($media), 404);

        return response()->file(Storage::disk('local')->path($media->path()), ['Content-Type' => $media->mime, 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function mediaState(Request $request, int $id): RedirectResponse
    {
        $media = $this->signage->setMediaActive($request->user(), $id, $request->boolean('active'));

        return redirect()->route('adm.tvs.media')->with('status', '«'.$media->title.'» '.($media->active ? 'reativado.' : 'desativado. As TVs que já o passam continuam até à próxima publicação.'));
    }

    public function createPlaylist(Request $request): RedirectResponse
    {
        $playlist = $this->signage->createPlaylist($request->user(), $request->only('name'));

        return redirect()->route('adm.tvs.playlists.show', $playlist->id)->with('status', 'Playlist criada. Junte imagens, vídeos ou menus.');
    }

    public function playlist(Request $request, int $id): View
    {
        $establishment = $request->user()->establishment_id;
        $playlist = TvPlaylist::where('establishment_id', $establishment)->with('items.media', 'items.category')->findOrFail($id);

        return view('adm.tvs.playlist', [
            'playlist' => $playlist,
            'images' => TvMedia::where('establishment_id', $establishment)->where('type', 'image')->where('active', true)->orderBy('title')->get(),
            'videos' => TvMedia::where('establishment_id', $establishment)->where('type', 'video')->where('active', true)->orderBy('title')->get(),
            'categories' => Category::where('establishment_id', $establishment)->where('active', true)->orderBy('name')->get(),
            'usedBy' => Device::where('establishment_id', $establishment)->where('kind', 'TV')->where(fn ($query) => $query
                ->whereIn('id', TvScreen::where('default_playlist_id', $playlist->id)->select('device_id'))
                ->orWhereIn('id', TvScheduleSlot::where('playlist_id', $playlist->id)->select('device_id')))->orderBy('code')->get(),
        ]);
    }

    public function addItem(Request $request, int $id): RedirectResponse
    {
        $this->signage->addItem($request->user(), $id, $request->only(['version', 'type', 'media_id', 'category_id', 'title', 'duration_seconds']));

        return redirect()->route('adm.tvs.playlists.show', $id)->with('status', 'Item acrescentado. Publique nas TVs para o mostrar.');
    }

    public function updateItem(Request $request, int $id, int $item): RedirectResponse
    {
        $this->signage->updateItem($request->user(), $id, $item, $request->only(['version', 'title', 'duration_seconds']));

        return redirect()->route('adm.tvs.playlists.show', $id)->with('status', 'Item alterado.');
    }

    public function moveItem(Request $request, int $id, int $item, string $direction): RedirectResponse
    {
        $this->signage->moveItem($request->user(), $id, $item, $direction, $request->only('version'));

        return redirect()->route('adm.tvs.playlists.show', $id);
    }

    public function removeItem(Request $request, int $id, int $item): RedirectResponse
    {
        $this->signage->removeItem($request->user(), $id, $item, $request->only('version'));

        return redirect()->route('adm.tvs.playlists.show', $id)->with('status', 'Item retirado da playlist.');
    }

    public function configure(Request $request, int $device): RedirectResponse
    {
        $this->signage->configure($request->user(), $device, $request->only(['version', 'default_playlist_id']));

        return redirect()->route('adm.tvs.index')->with('status', 'Playlist principal guardada. Pré-visualize e publique para a TV a receber.');
    }

    public function addSlot(Request $request, int $device): RedirectResponse
    {
        $this->signage->addSlot($request->user(), $device, $request->only(['version', 'playlist_id', 'start', 'end']));

        return redirect()->route('adm.tvs.index')->with('status', 'Horário acrescentado. Publique para a TV o seguir.');
    }

    public function removeSlot(Request $request, int $device, int $slot): RedirectResponse
    {
        $this->signage->removeSlot($request->user(), $device, $slot, $request->only('version'));

        return redirect()->route('adm.tvs.index')->with('status', 'Horário removido. Publique para a TV o deixar de seguir.');
    }

    public function publish(Request $request, int $device): RedirectResponse
    {
        $publication = $this->signage->publish($request->user(), $device, $request->only('checksum'));

        return redirect()->route('adm.tvs.index')->with('status', 'Publicação n.º '.$publication->number.' pronta. A TV descarrega tudo e só depois troca de conteúdo (até 30 s depois de pedir).');
    }

    public function preview(Request $request, int $device): View
    {
        $tv = Device::where('establishment_id', $request->user()->establishment_id)->where('kind', 'TV')->findOrFail($device);

        return view('tv.player', ['tv' => $tv, 'preview' => true, 'manifestUrl' => route('adm.tvs.preview.manifest', $tv->id, false),
            'mediaUrl' => '/adm/tvs/conteudos/']);
    }

    /** Draft manifest in the player's format; preview files are fetched by id from the library route. */
    public function previewManifest(Request $request, int $device): JsonResponse
    {
        $tv = Device::where('establishment_id', $request->user()->establishment_id)->where('kind', 'TV')->findOrFail($device);
        $draft = Signage::draft($tv);
        $manifest = $draft['manifest'];
        $ids = TvMedia::where('establishment_id', $tv->establishment_id)->whereIn('checksum', collect($manifest['assets'])->pluck('checksum'))->pluck('id', 'checksum');
        $manifest['assets'] = collect($manifest['assets'])->map(fn (array $asset) => $asset + ['url' => '/adm/tvs/conteudos/'.$ids[$asset['checksum']]])->all();

        return response()->json([
            'device' => $tv->code,
            'publication' => ['number' => 0, 'checksum' => $draft['checksum']] + $manifest,
            'problems' => $draft['problems'],
            'menu' => $manifest['menu'] ? Signage::menu($tv->establishment_id) : null,
            'server_time' => now()->getTimestampMs(), 'utc_offset_minutes' => now()->setTimezone(config('restaurant.timezone'))->utcOffset(),
            'poll_seconds' => Signage::POLL_SECONDS, 'menu_max_age_minutes' => (int) config('restaurant.tv_menu_max_age_minutes'),
        ])->header('Cache-Control', 'no-store');
    }
}
