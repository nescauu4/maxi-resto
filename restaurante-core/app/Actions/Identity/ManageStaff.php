<?php

namespace App\Actions\Identity;

use App\Models\Establishment;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ManageStaff
{
    public function save(User $actor, ?User $target, array $data): array
    {
        abort_unless($actor->fresh()->hasPermission('identity.users.manage'), 403);
        if ($target) {
            app(ManageAccess::class)->authorize($actor, $target, 'identity.users.manage');
        }

        return DB::transaction(function () use ($actor, $target, $data) {
            Establishment::whereKey($actor->establishment_id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->fresh()->hasPermission('identity.users.manage'), 403);
            if ($target) {
                $target = User::whereKey($target->id)->lockForUpdate()->firstOrFail();
                if ((int) $data['version'] !== $target->access_version) {
                    throw ValidationException::withMessages(['version' => 'Esta conta foi alterada. Reabra o formulário antes de guardar.']);
                }
            }
            if (isset($data['username']) && is_string($data['username'])) {
                $data['username'] = Str::lower(trim($data['username']));
            }
            $valid = Validator::make($data, [
                'name' => ['required', 'string', 'max:160'],
                'username' => ['required', 'regex:/^[a-z0-9._-]{3,80}$/', Rule::unique('users', 'username')->ignore($target?->id)],
                'reason' => ['required', 'string', 'min:5', 'max:500'],
            ])->validate();
            $before = $target?->only(['name', 'username']);
            $creating = ! $target;
            $target ??= new User;
            $target->fill(['name' => $valid['name'], 'username' => $valid['username']]);
            if ($creating) {
                $target->establishment_id = $actor->establishment_id;
                $target->password = Str::random(80);
                $target->must_change_password = true;
            }
            $target->save();
            if ($creating) {
                DB::table('user_establishment')->insert(['user_id' => $target->id, 'establishment_id' => $actor->establishment_id, 'active' => true]);
                if (! empty($data['roles'])) {
                    app(ManageAccess::class)->permissions($actor, $target, $data['roles'], [], $data['reason']);
                }
            } else {
                app(ManageAccess::class)->revokeSessions($target);
            }
            Audit::entity($actor, $creating ? 'identity.user_created' : 'identity.user_updated', 'user', $target->id, $before ?? [], $target->only(['name', 'username']), $valid['reason']);
            $secret = $creating ? app(RecoverAccount::class)->execute($actor, $target, $valid['reason']) : null;

            return ['user' => $target->fresh(), 'secret' => $secret];
        });
    }

    public function effective(User $user): array
    {
        $scope = $user->establishment_id;
        $overrides = DB::table('permission_user')->where('user_id', $user->id)->where('establishment_id', $scope)->pluck('effect', 'permission_id');

        return DB::table('permissions')->orderBy('code')->get()->map(function ($permission) use ($user, $scope, $overrides) {
            $roles = DB::table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')
                ->join('permission_role', 'permission_role.role_id', '=', 'roles.id')
                ->where('user_id', $user->id)->where('establishment_id', $scope)->where('roles.active', true)
                ->where('permission_id', $permission->id)->pluck('roles.name')->all();
            $effect = $overrides[$permission->id] ?? null;

            return ['code' => $permission->code, 'label' => (config('permissions')[$permission->code] ?? $permission->code),
                'roles' => $roles, 'effect' => $effect, 'allowed' => $user->hasPermission($permission->code)];
        })->all();
    }
}
