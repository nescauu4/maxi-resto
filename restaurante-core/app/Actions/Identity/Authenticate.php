<?php

namespace App\Actions\Identity;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class Authenticate
{
    public function execute(string $username, string $password): ?array
    {
        return DB::transaction(function () use ($username, $password) {
            $user = User::where('username', Str::lower(trim($username)))->lockForUpdate()->first();
            if (! $user) {
                // Consume a comparable password hash workload without storing unknown usernames.
                Hash::make($password);

                return null;
            }
            if (! $user->active || ! $user->establishment->active || ! DB::table('user_establishment')->where('user_id', $user->id)->where('establishment_id', $user->establishment_id)->where('active', true)->exists()) {
                return null;
            }
            $recovery = false;
            if (! Hash::check($password, $user->password)) {
                $token = DB::table('recovery_secrets')->where('user_id', $user->id)->lockForUpdate()->first();
                if (! $token || $token->consumed_at || now()->greaterThan($token->expires_at) || ! Hash::check($password, $token->secret_hash)) {
                    return null;
                }
                DB::table('recovery_secrets')->where('id', $token->id)->update(['consumed_at' => now()]);
                app(ManageAccess::class)->revokeSessions($user);
                $recovery = true;
            }
            Audit::record($user, 'auth.login', $user, ['source' => $recovery ? 'recovery' : 'password']);

            return ['user' => $user, 'recovery' => $recovery];
        });
    }
}
