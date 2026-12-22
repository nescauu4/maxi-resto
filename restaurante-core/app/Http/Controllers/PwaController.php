<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * MVL-D: public PWA files. The service worker only keeps the versioned layout files (CSS, JS, icons) and shows a
 * «sem ligação» page; it never keeps pages, data or form submissions, so nothing private stays on the phone.
 */
class PwaController extends Controller
{
    public const CACHE_PREFIX = 'restaurante-';

    public function serviceWorker(): Response
    {
        $assets = $this->assets();
        $version = substr(hash('sha256', json_encode($assets).hash_file('sha256', resource_path('views/pwa/sw.blade.php'))), 0, 16);

        return response()->view('pwa.sw', ['assets' => $assets, 'cache' => self::CACHE_PREFIX.$version, 'prefix' => self::CACHE_PREFIX])
            ->header('Content-Type', 'text/javascript; charset=utf-8')
            ->header('Cache-Control', 'no-store')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    public function manifest(): JsonResponse
    {
        $icon = fn (string $file, string $size, string $purpose) => ['src' => asset('icons/'.$file), 'sizes' => $size, 'type' => 'image/png', 'purpose' => $purpose];

        return response()->json([
            'name' => 'MVL · Equipa',
            'short_name' => 'MVL',
            'description' => 'Mesas, pedidos e chamadas da equipa no servidor local do restaurante.',
            'lang' => 'pt-MZ',
            'start_url' => route('mvl.index', absolute: false),
            'scope' => route('mvl.index', absolute: false),
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => '#06687c',
            'icons' => [
                $icon('equipa-192.png', '192x192', 'any'),
                $icon('equipa-512.png', '512x512', 'any'),
                $icon('equipa-maskable-512.png', '512x512', 'maskable'),
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'no-cache'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Files of the current build (from the Vite manifest) plus the icons; the list changes with every build.
     *
     * @return list<string>
     */
    private function assets(): array
    {
        $files = [];
        $manifest = public_path('build/manifest.json');
        if (is_file($manifest)) {
            foreach (json_decode((string) file_get_contents($manifest), true) ?: [] as $entry) {
                foreach (array_merge([$entry['file'] ?? null], $entry['css'] ?? []) as $file) {
                    if (is_string($file) && $file !== '') {
                        $files[] = asset('build/'.$file);
                    }
                }
            }
        }
        foreach (['equipa-192.png', 'equipa-512.png', 'equipa-maskable-512.png'] as $icon) {
            $files[] = asset('icons/'.$icon);
        }

        return array_values(array_unique($files));
    }
}
