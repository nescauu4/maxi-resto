<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Establishment;
use App\Models\Hall;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\RestaurantTable;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class IntegrityTest extends FoundationTestCase
{
    private function product(): Product
    {
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'BEB', 'name' => 'Bebidas']);

        return Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => 'AGUA', 'name' => 'Água', 'base_unit' => 'un']);
    }

    public function test_tests_use_mysql_and_separate_database(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $this->assertStringStartsWith('8.4.', DB::selectOne('SELECT VERSION() AS version')->version);
    }

    public function test_optional_demo_is_repeatable_and_has_no_employees_or_paired_devices(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);
        $this->assertDatabaseCount('restaurant_tables', 20);
        $this->assertSame(4, DB::table('devices')->where('kind', 'POS')->count());
        $this->assertSame(1, DB::table('devices')->where('kind', 'KDS')->count());
        $this->assertSame(2, DB::table('devices')->where('kind', 'TV')->count());
        $this->assertSame(0, DB::table('devices')->where('active', true)->count());
        $this->assertDatabaseCount('users', 0);
    }

    public function test_duplicate_table_codes_are_rejected_in_mysql(): void
    {
        $hall = Hall::create(['establishment_id' => $this->establishment->id, 'code' => 'S1', 'name' => 'Salão']);
        $row = ['establishment_id' => $this->establishment->id, 'hall_id' => $hall->id, 'code' => 'M01', 'name' => 'Mesa'];
        RestaurantTable::create($row);
        $this->expectException(QueryException::class);
        RestaurantTable::create($row);
    }

    public function test_table_cannot_reference_hall_in_another_establishment(): void
    {
        $other = Establishment::create(['code' => 'OTHER', 'name' => 'Outro']);
        $hall = Hall::create(['establishment_id' => $other->id, 'code' => 'S1', 'name' => 'Salão']);
        $this->expectException(QueryException::class);
        RestaurantTable::create(['establishment_id' => $this->establishment->id, 'hall_id' => $hall->id, 'code' => 'M01', 'name' => 'Mesa']);
    }

    public function test_product_cannot_reference_category_in_another_establishment(): void
    {
        $other = Establishment::create(['code' => 'OTHER', 'name' => 'Outro']);
        $category = Category::create(['establishment_id' => $other->id, 'code' => 'BEB', 'name' => 'Bebidas']);
        $this->expectException(QueryException::class);
        Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => 'P1', 'name' => 'Produto', 'base_unit' => 'un']);
    }

    public function test_decimal_prices_round_trip_exactly_as_strings(): void
    {
        $product = $this->product();
        $price = ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $product->id, 'version' => 1, 'unit_price' => '1234567890123.123456', 'valid_from' => now()]);
        $this->assertSame('1234567890123.123456', $price->fresh()->unit_price);
        $this->assertSame('MZN', $price->fresh()->currency);
    }

    public function test_negative_price_is_rejected_by_mysql(): void
    {
        $product = $this->product();
        $this->expectException(QueryException::class);
        ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $product->id, 'version' => 1, 'unit_price' => '-0.010000', 'valid_from' => now()]);
    }

    public function test_foreign_currency_is_rejected_by_mysql(): void
    {
        $product = $this->product();
        $this->expectException(QueryException::class);
        ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $product->id, 'version' => 1, 'unit_price' => '100.000000', 'currency' => 'USD', 'valid_from' => now()]);
    }

    public function test_referenced_hall_cannot_be_deleted(): void
    {
        $hall = Hall::create(['establishment_id' => $this->establishment->id, 'code' => 'S1', 'name' => 'Salão']);
        RestaurantTable::create(['establishment_id' => $this->establishment->id, 'hall_id' => $hall->id, 'code' => 'M01', 'name' => 'Mesa']);
        $this->expectException(QueryException::class);
        $hall->delete();
    }
}
