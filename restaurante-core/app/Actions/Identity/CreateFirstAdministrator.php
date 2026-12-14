<?php

namespace App\Actions\Identity;

use App\Models\Establishment;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class CreateFirstAdministrator
{
    public function execute(string $username, string $name, string $password, string $establishmentCode, string $establishmentName): User
    {
        Validator::make(compact('username', 'name', 'password', 'establishmentCode', 'establishmentName'), [
            'establishmentCode' => ['required', 'regex:/^[a-zA-Z0-9_-]{1,40}$/'],
            'establishmentName' => ['required', 'string', 'max:160'],
            'username' => ['required', 'regex:/^[a-zA-Z0-9._-]{3,80}$/'], 'name' => ['required', 'string', 'max:160'],
            'password' => ['required', 'string', 'min:12', 'max:128'],
        ])->validate();

        return DB::transaction(function () use ($username, $name, $password, $establishmentCode, $establishmentName) {
            Establishment::firstOrCreate(['code' => $establishmentCode], ['name' => $establishmentName]);
            $establishment = Establishment::where('code', $establishmentCode)->lockForUpdate()->firstOrFail();
            // Single-installation bootstrap; subsequent staff management belongs to ADM.
            if (User::exists()) {
                throw ValidationException::withMessages(['user' => 'O primeiro administrador já foi criado.']);
            }
            $user = new User(compact('username', 'name', 'password'));
            $user->establishment_id = $establishment->id;
            $user->save();
            DB::table('user_establishment')->insert(['user_id' => $user->id, 'establishment_id' => $establishment->id, 'active' => true]);
            $role = DB::table('roles')->where('code', 'admin')->value('id');
            if (! $role) {
                throw new \LogicException('Execute db:seed antes de criar o administrador.');
            }
            DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => $role, 'establishment_id' => $establishment->id]);
            Audit::record(null, 'identity.first_administrator_created', $user, ['source' => 'local-console']);

            return $user;
        });
    }
}
