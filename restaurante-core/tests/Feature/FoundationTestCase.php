<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\User;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

abstract class FoundationTestCase extends TestCase
{
    use RefreshDatabase;

    protected Establishment $establishment;

    protected string $password;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessSeeder::class);
        $this->establishment = Establishment::create(['code' => 'TEST', 'name' => 'Restaurante de teste']);
        $this->password = Str::random(24);
    }

    protected function user(string $role = 'cashier', ?Establishment $establishment = null): User
    {
        $user = User::factory()->create(['establishment_id' => ($establishment ?? $this->establishment)->id, 'password' => $this->password]);
        $this->grantRole($user, $role);

        return $user;
    }

    protected function grantRole(User $user, string $role): void
    {
        DB::table('role_user')->insertOrIgnore(['user_id' => $user->id, 'role_id' => DB::table('roles')->where('code', $role)->value('id'), 'establishment_id' => $user->establishment_id]);
    }

    protected function signedIn(User $user): static
    {
        return $this->actingAs($user)->withSession(['access_version' => $user->access_version]);
    }
}
