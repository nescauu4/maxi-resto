<?php

namespace App\Actions\Identity;

use App\Models\Establishment;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageAccess
{
    public function authorize(User $actor, User $target, string $permission): void
    {
        if ($actor->establishment_id !== $target->establishment_id || ! $actor->fresh()->hasPermission($permission)) {
            Audit::record($actor, 'identity.access_denied', null, ['source' => 'identity']);
            throw new AuthorizationException('Sem permissão para esta operação.');
        }
    }

    private function lock(User $actor, User $target, string $permission): array
    {
        // Serialize administrative changes per establishment, including the last-admin check.
        Establishment::whereKey($target->establishment_id)->lockForUpdate()->firstOrFail();
        $actor = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
        $target = User::whereKey($target->id)->lockForUpdate()->firstOrFail();
        $this->authorize($actor, $target, $permission);

        return [$actor, $target];
    }

    public function permissions(User $actor, User $target, array $roles, array $overrides, string $reason, ?int $version = null): void
    {
        $this->authorize($actor, $target, 'identity.permissions.manage');
        if ($actor->is($target)) {
            Audit::record($actor, 'identity.self_change_denied', $target, ['reason' => $reason]);
            throw ValidationException::withMessages(['user' => 'Não pode alterar os seus próprios direitos.']);
        }
        DB::transaction(function () use ($actor, $target, $roles, $overrides, $reason, $version) {
            [$actor,$target] = $this->lock($actor, $target, 'identity.permissions.manage');
            if ($version !== null && $version !== $target->access_version) {
                throw ValidationException::withMessages(['version' => 'A conta mudou entretanto. Reabra o formulário.']);
            }
            $scope = $target->establishment_id;
            $beforeRoles = DB::table('role_user')->where('user_id', $target->id)->where('establishment_id', $scope)->pluck('role_id')->all();
            $beforeOverrides = DB::table('permission_user')->where('user_id', $target->id)->where('establishment_id', $scope)->get(['permission_id', 'effect'])->toArray();
            $roleIds = DB::table('roles')->whereIn('code', $roles)->where('active', true)->pluck('id');
            if ($roleIds->count() !== count(array_unique($roles))) {
                throw ValidationException::withMessages(['roles' => 'Perfil inválido.']);
            }
            DB::table('role_user')->where('user_id', $target->id)->where('establishment_id', $scope)->delete();
            foreach ($roleIds as $id) {
                DB::table('role_user')->insert(['user_id' => $target->id, 'role_id' => $id, 'establishment_id' => $scope]);
            }
            DB::table('permission_user')->where('user_id', $target->id)->where('establishment_id', $scope)->delete();
            foreach ($overrides as $code => $effect) {
                $id = DB::table('permissions')->where('code', $code)->value('id');
                if (! $id || ! in_array($effect, ['allow', 'deny'], true)) {
                    throw ValidationException::withMessages(['permissions' => 'Permissão ou efeito inválido.']);
                }
                DB::table('permission_user')->insert(['user_id' => $target->id, 'permission_id' => $id, 'establishment_id' => $scope, 'effect' => $effect]);
            }
            $this->preserveAdministrator($scope);
            $this->revokeSessions($target);
            Audit::record($actor, 'identity.permissions_changed', $target, [
                'roles_before' => $beforeRoles, 'roles_after' => $roleIds->all(), 'permissions_before' => $beforeOverrides, 'permissions_after' => $overrides, 'reason' => $reason,
            ]);
        });
    }

    public function active(User $actor, User $target, bool $active, string $reason, ?int $version = null): void
    {
        $this->authorize($actor, $target, 'identity.users.manage');
        try {
            DB::transaction(function () use ($actor, $target, $active, $reason, $version) {
                [$actor,$target] = $this->lock($actor, $target, 'identity.users.manage');
                if ($version !== null && $version !== $target->access_version) {
                    throw ValidationException::withMessages(['version' => 'A conta mudou entretanto. Reabra o formulário.']);
                }
                $before = $target->active;
                $target->active = $active;
                $target->save();
                $this->preserveAdministrator($target->establishment_id);
                $this->revokeSessions($target);
                Audit::record($actor, 'identity.status_changed', $target, ['active_before' => $before, 'active_after' => $active, 'reason' => $reason]);
            });
        } catch (ValidationException $e) {
            Audit::record($actor, 'identity.status_denied', $target, ['reason' => $reason]);
            throw $e;
        }
    }

    private function preserveAdministrator(int $scope): void
    {
        $available = User::where('establishment_id', $scope)->where('active', true)->get()->contains(
            fn (User $user) => $user->hasPermission('identity.users.manage') && $user->hasPermission('identity.permissions.manage')
        );
        if (! $available) {
            throw ValidationException::withMessages(['user' => 'É necessário preservar um administrador ativo com acesso à gestão.']);
        }
    }

    public function revokeSessions(User $user): void
    {
        $user->increment('access_version');
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }
}
