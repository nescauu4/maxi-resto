<?php

namespace App\Actions\Pos;

use App\Models\User;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ManagerApproval
{
    public function consume(User $actor, int $command, string $operation, array $snapshot, array $data, string $permission = 'cash.authorize'): void
    {
        Validator::make($data, [
            'manager_username' => ['required', 'string', 'max:80'],
            'manager_password' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ])->validate();
        $username = Str::lower(trim($data['manager_username']));
        $key = 'pos-approval:'.hash('sha256', $actor->establishment_id.'|'.$username);
        $limiter = new RateLimiter(Cache::store('file'));
        abort_if($limiter->tooManyAttempts($key, 5), 429, 'Aguarde antes de tentar outra autorização.');
        $manager = User::where('username', $username)->where('establishment_id', $actor->establishment_id)->first();
        if (! $manager || ! $manager->hasPermission($permission) || $manager->must_change_password || ! Hash::check($data['manager_password'], $manager->password)) {
            $limiter->hit($key, 60);
            throw ValidationException::withMessages(['manager_username' => 'Não foi possível autorizar. Confirme o acesso e a palavra-passe do gerente.']);
        }
        DB::table('pos_approvals')->insert([
            'establishment_id' => $actor->establishment_id, 'command_id' => $command, 'requester_id' => $actor->id,
            'approver_id' => $manager->id, 'operation' => $operation, 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            'reason' => $data['reason'], 'self_approved' => $manager->id === $actor->id, 'consumed_at' => now(),
        ]);
    }
}
