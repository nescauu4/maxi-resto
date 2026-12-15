<?php

namespace App\Http\Controllers;

use App\Actions\Identity\Authenticate;
use App\Actions\Identity\ManageAccess;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function create()
    {
        return view('auth.login');
    }

    public function store(Request $request, Authenticate $authenticate)
    {
        $data = $request->validate(['username' => ['required', 'string', 'max:80'], 'password' => ['required', 'string', 'max:255']]);
        $key = 'login:'.hash('sha256', Str::lower(trim($data['username'])).'|'.$request->ip());
        $originKey = 'login-origin:'.hash('sha256', (string) $request->ip());
        if (RateLimiter::tooManyAttempts($key, 5) || RateLimiter::tooManyAttempts($originKey, 50)) {
            abort(429, 'Demasiadas tentativas. Aguarde um minuto e tente novamente.');
        }
        $result = $authenticate->execute($data['username'], $data['password']);
        if (! $result) {
            $attempts = RateLimiter::hit($key, 60);
            RateLimiter::hit($originKey, 60);
            if ($attempts === 5) {
                Audit::record(null, 'auth.login_limited');
            }
            throw ValidationException::withMessages(['username' => 'Utilizador ou palavra-passe inválidos.']);
        }
        RateLimiter::clear($key);
        Auth::login($result['user']);
        $request->session()->regenerate();
        $request->session()->put(['access_version' => $result['user']->access_version, 'recovery_authenticated' => $result['recovery']]);

        return redirect()->intended($result['user']->must_change_password ? route('password.edit') : route('home'));
    }

    public function destroy(Request $request)
    {
        Audit::record($request->user(), 'auth.logout', $request->user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // MVL-D: the browser also drops this site's caches and service workers (only honoured over HTTPS).
        return redirect()->route('login')->header('Clear-Site-Data', '"cache", "storage"');
    }

    public function editPassword()
    {
        return view('auth.password');
    }

    public function updatePassword(Request $request, ManageAccess $access)
    {
        $rules = ['password' => ['required', 'string', 'min:12', 'max:128', 'confirmed']];
        if (! $request->session()->get('recovery_authenticated')) {
            $rules['current_password'] = ['required', 'current_password'];
        }
        $data = $request->validate($rules);
        $user = DB::transaction(function () use ($request, $data, $access) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->active && $request->session()->get('access_version') === $user->access_version, 403);
            if (Hash::check($data['password'], $user->password)) {
                throw ValidationException::withMessages(['password' => 'Escolha uma palavra-passe diferente da anterior.']);
            }
            $user->password = $data['password'];
            $user->must_change_password = false;
            $user->save();
            DB::table('recovery_secrets')->where('user_id', $user->id)->delete();
            $access->revokeSessions($user);
            Audit::record($user, 'identity.password_changed', $user);

            return $user;
        });
        Auth::setUser($user);
        $request->session()->regenerate();
        $request->session()->put(['access_version' => $user->access_version, 'recovery_authenticated' => false]);

        return redirect()->route('home')->with('status', 'Palavra-passe alterada.');
    }
}
