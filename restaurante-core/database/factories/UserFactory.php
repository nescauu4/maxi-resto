<?php

namespace Database\Factories;

use App\Models\Establishment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return ['establishment_id' => fn () => Establishment::create(['code' => Str::random(12), 'name' => 'Restaurante de teste'])->id,
            'name' => 'Utilizador de teste', 'username' => strtolower(Str::random(16)), 'password' => Str::random(32)];
    }

    public function configure(): static
    {
        return $this->afterCreating(fn (User $u) => DB::table('user_establishment')->insertOrIgnore(['user_id' => $u->id, 'establishment_id' => $u->establishment_id, 'active' => true]));
    }
}
