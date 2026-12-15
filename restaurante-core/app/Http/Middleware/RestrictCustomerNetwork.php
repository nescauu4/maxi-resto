<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * MVL-06: a phone on the customers' Wi-Fi (MVL_CLIENT_NETWORKS) only reaches the table menu, never the login, the POS,
 * the ADM or the staff MVL. It complements, and does not replace, isolating that Wi-Fi in the router.
 */
class RestrictCustomerNetwork
{
    /** Paths a customer phone needs: the QR link, the table pages and the public PWA files. */
    private const ALLOWED = ['m/*', 'mesa', 'mesa/*', 'sw.js', 'build/*', 'icons/*', 'favicon.ico', 'robots.txt'];

    public function handle(Request $request, Closure $next): Response
    {
        if (self::fromCustomerNetwork($request) && ! $request->is(...self::ALLOWED)) {
            abort(404);
        }

        return $next($request);
    }

    public static function fromCustomerNetwork(Request $request): bool
    {
        $networks = self::networks();

        return $networks !== [] && $request->ip() !== null && IpUtils::checkIp($request->ip(), $networks);
    }

    /**
     * Configured networks (CIDR list); empty when the restaurant has not separated the customers' Wi-Fi.
     *
     * @return list<string>
     */
    public static function networks(): array
    {
        $value = config('restaurant.customer_networks', []);
        $items = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_filter(array_map('trim', $items), fn (string $item) => $item !== ''));
    }
}
