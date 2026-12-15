<?php

namespace App\Http\Controllers\Mvl;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RestrictCustomerNetwork;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * MVL-06: what this phone and the server see of the connection, to fill the network rehearsal. It only reports; it does
 * not change any setting.
 */
class DiagnosticsController extends Controller
{
    public function show(Request $request): View
    {
        $networks = RestrictCustomerNetwork::networks();
        $invalid = array_values(array_filter($networks, fn (string $network) => ! $this->validNetwork($network)));
        $configured = parse_url((string) config('app.url'), PHP_URL_HOST);

        return view('mvl.diagnostics', [
            'address' => $request->getSchemeAndHttpHost(),
            'secure' => $request->isSecure(),
            'loopback' => in_array($request->getHost(), ['localhost', '127.0.0.1', '::1', '[::1]'], true),
            'ip' => $request->ip(),
            'appUrl' => (string) config('app.url'),
            'appUrlMatches' => $configured === $request->getHost(),
            'secureCookie' => (bool) config('session.secure'),
            'networks' => $networks,
            'invalidNetworks' => $invalid,
            'serverTime' => now()->timezone(config('restaurant.timezone'))->format('d/m/Y H:i:s'),
        ]);
    }

    public function ping(): JsonResponse
    {
        return response()->json(['server_time' => now()->getTimestampMs()], 200, ['Cache-Control' => 'no-store, private']);
    }

    private function validNetwork(string $network): bool
    {
        [$address, $mask] = array_pad(explode('/', $network, 2), 2, null);
        $max = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? 32 : (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? 128 : null);

        return $max !== null && ($mask === null || (ctype_digit($mask) && (int) $mask <= $max)) && IpUtils::checkIp($address, $network);
    }
}
