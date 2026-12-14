<?php

namespace App\Http\Controllers\Adm;

use App\Actions\Identity\ManageAccess;
use App\Actions\Identity\ManageStaff;
use App\Actions\Identity\RecoverAccount;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IdentityController extends Controller
{
    public function index(Request $request): mixed
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:80'], 'active' => ['nullable', 'in:0,1'], 'role' => ['nullable', 'string', 'max:40']]);
        $query = User::where('establishment_id', $request->user()->establishment_id);
        if (! empty($filters['q'])) {
            $query->where(fn ($q) => $q->where('name', 'like', '%'.$filters['q'].'%')->orWhere('username', 'like', '%'.$filters['q'].'%'));
        }
        if (isset($filters['active'])) {
            $query->where('active', $filters['active']);
        }
        if (! empty($filters['role'])) {
            $query->whereIn('id', DB::table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')
                ->where('establishment_id', $request->user()->establishment_id)->where('roles.code', $filters['role'])->select('user_id'));
        }
        $users = $query->orderBy('name')->paginate(20)->withQueryString();
        $roles = DB::table('roles')->where('active', true)->orderBy('name')->get();
        $roleNames = DB::table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')->where('establishment_id', $request->user()->establishment_id)->whereIn('user_id', $users->pluck('id'))->get(['user_id', 'roles.name'])->groupBy('user_id');

        return $request->expectsJson() ? response()->json(['users' => $users->items()]) : view('adm.users.index', compact('users', 'roles', 'roleNames'));
    }

    public function create(): mixed
    {
        return view('adm.users.create', ['roles' => DB::table('roles')->where('active', true)->orderBy('name')->get()]);
    }

    public function store(Request $request, ManageStaff $staff): mixed
    {
        $request->validate(['current_password' => ['required', 'current_password'], 'roles' => ['sometimes', 'array'], 'roles.*' => ['string', 'distinct']]);
        $result = $staff->save($request->user(), null, $request->all());

        return $this->secret($request, $result['secret'], 'Acesso inicial de '.$result['user']->name, route('adm.users.show', $result['user']));
    }

    public function show(Request $request, User $user, ManageAccess $access, ManageStaff $staff): mixed
    {
        $access->authorize($request->user(), $user, 'identity.users.manage');
        $roles = DB::table('roles')->where('active', true)->orderBy('name')->get();
        $assigned = DB::table('role_user')->where('user_id', $user->id)->where('establishment_id', $user->establishment_id)->pluck('role_id')->all();
        $effective = $staff->effective($user);
        $sessions = DB::table('sessions')->where('user_id', $user->id)->where('last_activity', '>=', now()->subMinutes(config('session.lifetime'))->timestamp)->count();

        return view('adm.users.show', compact('user', 'roles', 'assigned', 'effective', 'sessions'));
    }

    public function update(Request $request, User $user, ManageStaff $staff): mixed
    {
        $request->validate(['current_password' => ['required', 'current_password'], 'version' => ['required', 'integer', 'min:1']]);
        $staff->save($request->user(), $user, $request->all());

        return redirect()->route('adm.users.show', $user)->with('status', 'Conta atualizada. As sessões anteriores foram revogadas.');
    }

    public function permissions(Request $request, User $user, ManageAccess $access): mixed
    {
        if (! $request->expectsJson()) {
            $request->merge(['roles' => $request->input('roles', []), 'permissions' => $request->input('permissions', [])]);
        }
        $data = $request->validate([
            'current_password' => ['required', 'current_password'], 'reason' => ['required', 'string', 'min:5', 'max:500'],
            'version' => ['required', 'integer', 'min:1'], 'roles' => ['present', 'array'], 'roles.*' => ['string', 'distinct'],
            'permissions' => ['present', 'array'], 'permissions.*' => ['in:allow,deny,inherit'],
        ]);
        $access->permissions($request->user(), $user, $data['roles'], array_filter($data['permissions'], fn ($v) => $v !== 'inherit'), $data['reason'], $data['version']);

        return $this->success($request, $user, 'Permissões atualizadas. Sessões anteriores revogadas.');
    }

    public function active(Request $request, User $user, ManageAccess $access): mixed
    {
        $data = $request->validate(['current_password' => ['required', 'current_password'], 'reason' => ['required', 'string', 'min:5', 'max:500'], 'active' => ['required', 'boolean'], 'version' => ['required', 'integer', 'min:1']]);
        $access->active($request->user(), $user, (bool) $data['active'], $data['reason'], $data['version']);

        return $this->success($request, $user, 'Estado atualizado.');
    }

    public function recover(Request $request, User $user, RecoverAccount $recovery): mixed
    {
        $data = $request->validate(['current_password' => ['required', 'current_password'], 'reason' => ['required', 'string', 'min:5', 'max:500'], 'version' => ['required', 'integer', 'min:1']]);
        $secret = $recovery->execute($request->user(), $user, $data['reason'], false, $data['version']);

        return $this->secret($request, $secret, 'Recuperação de '.$user->name, route('adm.users.show', $user));
    }

    private function success(Request $request, User $user, string $message): mixed
    {
        return $request->expectsJson() ? response()->json(['message' => $message]) : redirect()->route('adm.users.show', $user)->with('status', $message);
    }

    private function secret(Request $request, string $secret, string $title, string $returnUrl): mixed
    {
        if ($request->expectsJson()) {
            return response()->json(['secret' => $secret, 'expires_in_minutes' => 30])->header('Cache-Control', 'no-store');
        }

        return response()->view('adm.secret', compact('secret', 'title', 'returnUrl') + ['help' => 'Válido durante 30 minutos, para uma única entrada. O funcionário terá de definir a sua palavra-passe.'])->header('Cache-Control', 'no-store');
    }
}
