<?php

namespace Database\Seeders;

use App\Models\Device;
use App\Models\Establishment;
use App\Models\Hall;
use App\Models\RestaurantTable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \LogicException('Dados demonstrativos só em ambiente local ou de testes.');
        }
        DB::transaction(function () {
            $e = Establishment::firstOrCreate(['code' => 'DEMO'], ['name' => 'Restaurante demonstrativo']);
            $hall = Hall::firstOrCreate(['establishment_id' => $e->id, 'code' => 'S01'], ['name' => 'Salão principal']);
            for ($i = 1; $i <= 20; $i++) {
                RestaurantTable::firstOrCreate(['establishment_id' => $e->id, 'code' => sprintf('M%02d', $i)], ['hall_id' => $hall->id, 'name' => "Mesa $i", 'capacity' => 4]);
            }
            foreach (['POS' => 4, 'KDS' => 1, 'TV' => 2] as $kind => $count) {
                for ($i = 1; $i <= $count; $i++) {
                    Device::firstOrCreate(['establishment_id' => $e->id, 'code' => sprintf('%s%02d', $kind, $i)], ['name' => "$kind $i", 'kind' => $kind, 'active' => false]);
                }
            }
        });
    }
}
