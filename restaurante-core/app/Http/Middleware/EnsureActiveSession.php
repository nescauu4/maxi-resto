<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EnsureActiveSession
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user()?->fresh();
        if (! $user || ! $user->active || ! $user->establishment->active
            || ! DB::table('user_establishment')->where('user_id', $user->id)->where('establishment_id', $user->establishment_id)->where('active', true)->exists()
            || $request->session()->get('access_version') !== $user->access_version) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson() ? response()->json(['message' => 'Sessão terminada. Entre novamente.'], 401) : redirect()->route('login');
        }
        Auth::setUser($user);
        if ($user->must_change_password && ! $request->routeIs('password.*', 'logout')) {
            return $request->expectsJson() ? response()->json(['message' => 'Altere a palavra-passe antes de continuar.'], 403) : redirect()->route('password.edit');
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
