<?php

namespace App\Actions\Identity;

use App\Models\Establishment;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecoverAccount
{
    public function execute(?User $actor, User $target, string $reason, bool $maintenance = false, ?int $version = null): string
    {
        if (! $actor && ! $maintenance) {
            throw new AuthorizationException;
        }
        if ($actor) {
            app(ManageAccess::class)->authorize($actor, $target, 'identity.users.manage');
        }

        return DB::transaction(function () use ($actor, $target, $reason, $maintenance, $version) {
            Establishment::whereKey($target->establishment_id)->lockForUpdate()->firstOrFail();
            $target = User::whereKey($target->id)->lockForUpdate()->firstOrFail();
            if ($version !== null && $version !== $target->access_version) {
                throw ValidationException::withMessages(['version' => 'A conta mudou entretanto. Reabra o formulário.']);
            }
            if ($actor) {
                app(ManageAccess::class)->authorize($actor, $target, 'identity.users.manage');
            }
            abort_unless($target->active, 422, 'A conta está desativada.');
            $secret = Str::random(40);
            DB::table('recovery_secrets')->updateOrInsert(['user_id' => $target->id], [
                'secret_hash' => Hash::make($secret), 'expires_at' => now()->addMinutes(config('restaurant.recovery_minutes')), 'consumed_at' => null,
            ]);
            $target->password = Str::random(80);
            $target->must_change_password = true;
            $target->save();
            app(ManageAccess::class)->revokeSessions($target);
            Audit::record($actor, 'identity.recovery_issued', $target, ['reason' => $reason, 'source' => $maintenance ? 'local-maintenance' : 'administrator']);

            return $secret;
        });
    }
}
