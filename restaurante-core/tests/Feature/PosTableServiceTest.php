<?php

namespace Tests\Feature;

use App\Models\CashSession;
use App\Models\Category;
use App\Models\Device;
use App\Models\Hall;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ReceivingAccount;
use App\Models\RestaurantTable;
use App\Models\Sale;
use App\Models\ServiceAccount;
use App\Models\ServiceItem;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class PosTableServiceTest extends FoundationTestCase
{
    private User $cashier;

    private User $manager;

    private Product $product;

    /** @var Collection<int, RestaurantTable> */
    private Collection $tables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cashier = $this->user();
        $this->manager = $this->user('manager');
        $device = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'POS01', 'name' => 'POS de ensaio', 'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $this->signedIn($this->cashier)->withSession(['pos_terminal' => ['id' => $device->id, 'fingerprint' => $device->credential_hash]]);
        $hall = Hall::create(['establishment_id' => $this->establishment->id, 'code' => 'S01', 'name' => 'Salão principal']);
        $this->tables = collect([1, 2, 3])->map(fn ($n) => RestaurantTable::create(['establishment_id' => $this->establishment->id, 'hall_id' => $hall->id, 'code' => 'M0'.$n, 'name' => 'Mesa '.$n, 'capacity' => 4]));
        $this->product = $this->product('P01', 'Prato de ensaio', '100');
    }

    private function product(string $code, string $name, string $price, string $unit = 'un'): Product
    {
        $category = Category::firstOrCreate(['establishment_id' => $this->establishment->id, 'code' => 'CAT'], ['name' => 'Ensaio']);
        $product = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => $code, 'name' => $name, 'base_unit' => $unit, 'active' => true, 'pos_enabled' => true, 'version' => 1]);
        ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $product->id, 'version' => 1, 'unit_price' => $price, 'valid_from' => now()->subMinute()]);

        return $product;
    }

    private function command(string $operation, array $data = []): TestResponse
    {
        return $this->postJson(route('pos.command', $operation), $data + ['command_key' => (string) Str::uuid()]);
    }

    private function approval(?User $approver = null, string $reason = 'Operação autorizada em ensaio'): array
    {
        return ['manager_username' => ($approver ?? $this->manager)->username, 'manager_password' => $this->password, 'reason' => $reason];
    }

    private function openCash(): CashSession
    {
        return CashSession::findOrFail($this->command('open', ['opening' => '1000'] + $this->approval())->assertOk()->json('id'));
    }

    private function openTable(int ...$indexes): ServiceAccount
    {
        $ids = collect($indexes ?: [0])->map(fn ($index) => $this->tables[$index]->id)->all();

        return ServiceAccount::findOrFail($this->command('table-open', ['tables' => $ids, 'guests' => 3])->assertOk()->json('id'));
    }

    private function addItem(ServiceAccount $account, string $quantity = '3', ?Product $product = null): ServiceItem
    {
        $id = $this->command('table-item', ['account_id' => $account->id, 'version' => $account->fresh()->version,
            'product_id' => ($product ?? $this->product)->id, 'quantity' => $quantity])->assertOk()->json('item_id');

        return ServiceItem::findOrFail($id);
    }

    private function sell(ServiceAccount $account, array $quantities): TestResponse
    {
        return $this->command('table-sell', ['account_id' => $account->id, 'version' => $account->fresh()->version, 'quantities' => $quantities]);
    }

    private function payCash(Sale $sale, string $amount): TestResponse
    {
        return $this->command('payment', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'method' => 'cash', 'amount' => $amount, 'tendered' => $amount]);
    }

    private function close(ServiceAccount $account): TestResponse
    {
        return $this->command('table-close', ['account_id' => $account->id, 'version' => $account->fresh()->version]);
    }

    public function test_table_is_occupied_once_consumption_needs_no_cash_session_and_close_releases_it(): void
    {
        $account = $this->openTable(0);
        $this->assertSame(3, $account->guests);
        $this->command('table-open', ['tables' => [$this->tables[0]->id]])->assertConflict();
        $item = $this->addItem($account);
        $this->assertSame(30000, $item->total_cents);
        $this->assertSame('100.000000', $item->unit_price);
        $this->sell($account, [$item->id => '3'])->assertConflict();
        $this->close($account)->assertConflict();

        $this->openCash();
        $sale = Sale::findOrFail($this->sell($account, [$item->id => '3'])->assertOk()->json('id'));
        $this->assertSame($account->id, $sale->service_account_id);
        $this->assertNull($sale->pos_order_id);
        $this->close($account)->assertConflict();
        $this->payCash($sale, '300')->assertOk();
        $this->close($account)->assertOk()->assertJsonPath('released_tables', [$this->tables[0]->id]);

        $this->assertSame('closed', $account->fresh()->state);
        $this->command('table-item', ['account_id' => $account->id, 'version' => $account->fresh()->version, 'product_id' => $this->product->id, 'quantity' => '1'])->assertConflict();
        $this->assertNotSame($account->id, $this->openTable(0)->id);
    }

    public function test_split_by_items_never_sells_more_than_ordered(): void
    {
        $this->openCash();
        $account = $this->openTable(0);
        $item = $this->addItem($account, '3');
        $first = $this->sell($account, [$item->id => '1'])->assertOk()->json('id');
        $this->sell($account, [$item->id => '3'])->assertConflict();
        $this->sell($account, [$item->id => '1.5'])->assertUnprocessable();
        $stale = ['account_id' => $account->id, 'version' => $account->fresh()->version - 1, 'quantities' => [$item->id => '1']];
        $this->command('table-sell', $stale)->assertConflict();
        $second = $this->sell($account, [$item->id => '2'])->assertOk()->json('id');

        $this->assertNotSame($first, $second);
        $this->assertSame('3.000000', $item->fresh()->sold_quantity);
        $this->assertSame(30000, (int) Sale::sum('total_cents'));
        $this->assertSame(0, $item->fresh()->remainingCents());
        $this->sell($account, [$item->id => '1'])->assertConflict();
    }

    public function test_cumulative_rounding_makes_portions_add_up_to_full_price(): void
    {
        $this->openCash();
        $account = $this->openTable(0);
        $rice = $this->product('ARROZ', 'Arroz a peso', '0.333333', 'kg');
        $item = $this->addItem($account, '3', $rice);
        $this->assertSame(100, $item->total_cents);
        foreach (['1', '1', '1'] as $portion) {
            $this->sell($account, [$item->id => $portion])->assertOk();
        }
        $this->assertSame([33, 34, 33], Sale::orderBy('id')->pluck('total_cents')->all());
    }

    public function test_equal_split_by_people_keeps_every_cent(): void
    {
        $this->assertSame([3334, 3333, 3333], Money::split(10000, 3));
        $this->assertSame([1, 1, 0, 0], Money::split(2, 4));
        $this->openCash();
        $account = $this->openTable(0);
        $item = $this->addItem($account, '1');
        $sale = Sale::findOrFail($this->sell($account, [$item->id => '1'])->assertOk()->json('id'));

        $this->get(route('pos.sales.show', [$sale, 'pessoas' => 3]))->assertOk()
            ->assertSeeInOrder(['33,34 MZN', '33,33 MZN', '33,33 MZN'])->assertSee('value="33.34"', false);
        foreach (['33.34', '33.33', '33.33'] as $parcel) {
            $this->payCash($sale, $parcel)->assertOk();
        }
        $this->assertSame(0, $sale->fresh()->balance());
        $this->assertSame(10000, $sale->fresh()->paid_cents);
        $this->close($account)->assertOk();
    }

    public function test_transfer_moves_unsold_quantity_once_with_authorized_reason(): void
    {
        $source = $this->openTable(0);
        $target = $this->openTable(1);
        $item = $this->addItem($source, '5');
        $data = ['account_id' => $source->id, 'version' => $source->fresh()->version, 'target_account_id' => $target->id, 'quantities' => [$item->id => '2']];

        $this->command('table-transfer', $data)->assertUnprocessable();
        $this->command('table-transfer', $data + $this->approval($this->cashier))->assertUnprocessable();
        $this->command('table-transfer', array_replace($data, ['quantities' => [$item->id => '6']]) + $this->approval())->assertConflict();
        $this->command('table-transfer', array_replace($data, ['target_account_id' => $source->id]) + $this->approval())->assertUnprocessable();
        $retry = $data + $this->approval(reason: 'Cliente mudou de mesa') + ['command_key' => (string) Str::uuid()];
        $result = $this->command('table-transfer', $retry)->assertOk()->json();
        $this->assertEquals($result, $this->command('table-transfer', $retry)->assertOk()->json());

        $copy = ServiceItem::where('service_account_id', $target->id)->sole();
        $this->assertSame($item->id, $copy->origin_item_id);
        $this->assertSame('2.000000', $copy->quantity);
        $this->assertSame('3.000000', (string) $item->fresh()->remaining());
        $this->assertSame(50000, $item->fresh()->remainingCents() + $copy->remainingCents());
        $this->assertDatabaseHas('pos_approvals', ['operation' => 'service_transfer', 'approver_id' => $this->manager->id, 'reason' => 'Cliente mudou de mesa']);
    }

    public function test_cancel_unsold_item_requires_manager_and_records_physical_state(): void
    {
        $account = $this->openTable(0);
        $item = $this->addItem($account, '2');
        $data = ['account_id' => $account->id, 'version' => $account->fresh()->version, 'item_id' => $item->id, 'quantity' => '1'];

        $this->command('table-cancel-item', $data + ['physical_state' => 'used'] + $this->approval())->assertUnprocessable();
        $this->command('table-cancel-item', $data + ['physical_state' => 'not_used'] + $this->approval($this->cashier))->assertUnprocessable();
        $this->command('table-cancel-item', array_replace($data, ['quantity' => '3']) + ['physical_state' => 'not_used'] + $this->approval())->assertConflict();
        $this->command('table-cancel-item', $data + ['physical_state' => 'used', 'destination' => 'Servido e devolvido; descartado'] + $this->approval())->assertOk();

        $this->assertSame('1.000000', (string) $item->fresh()->remaining());
        $this->assertSame(10000, $item->fresh()->remainingCents());
        $this->assertDatabaseHas('service_item_cancellations', ['service_item_id' => $item->id, 'physical_state' => 'used', 'destination' => 'Servido e devolvido; descartado']);
    }

    public function test_join_and_release_tables_keep_one_table_and_respect_occupation(): void
    {
        $account = $this->openTable(0);
        $other = $this->openTable(1);
        $data = ['account_id' => $account->id];
        $this->command('table-add', $data + ['version' => $account->fresh()->version, 'table_id' => $this->tables[1]->id])->assertConflict();
        $this->command('table-add', $data + ['version' => $account->fresh()->version, 'table_id' => $this->tables[2]->id])->assertOk();
        $this->assertSame(['M01', 'M03'], $account->fresh()->tables->pluck('code')->all());
        $this->command('table-release', $data + ['version' => $account->fresh()->version, 'table_id' => $this->tables[0]->id])->assertOk();
        $this->command('table-release', $data + ['version' => $account->fresh()->version, 'table_id' => $this->tables[2]->id])->assertConflict();
        $this->assertSame(['M03'], $account->fresh()->tables->pluck('code')->all());
        $this->assertNotSame($other->id, $this->openTable(0)->id);
    }

    public function test_merge_requires_settled_source_and_moves_tables_and_items(): void
    {
        $this->openCash();
        $source = $this->openTable(0);
        $target = $this->openTable(1);
        $item = $this->addItem($source, '3');
        $sale = Sale::findOrFail($this->sell($source, [$item->id => '1'])->assertOk()->json('id'));
        $merge = fn () => $this->command('table-merge', ['account_id' => $source->id, 'version' => $source->fresh()->version, 'target_account_id' => $target->id] + $this->approval(reason: 'Grupo juntou as mesas'));

        $merge()->assertConflict();
        $this->payCash($sale, '100')->assertOk();
        $merge()->assertOk()->assertJsonPath('id', $target->id);

        $this->assertSame('merged', $source->fresh()->state);
        $this->assertSame($target->id, $source->fresh()->merged_into_id);
        $this->assertSame(['M01', 'M02'], $target->fresh()->tables->pluck('code')->all());
        $this->assertSame(20000, $target->fresh()->items->sum(fn ($line) => $line->remainingCents()));
        $this->assertSame($source->id, $sale->fresh()->service_account_id);
        $this->get(route('pos.tables.show', $source->id))->assertRedirect(route('pos.tables.show', $target->id));
    }

    public function test_close_waits_for_digital_confirmation_and_table_sales_reuse_corrections(): void
    {
        $this->openCash();
        $account = $this->openTable(0);
        $item = $this->addItem($account, '2');
        $sale = Sale::findOrFail($this->sell($account, [$item->id => '2'])->assertOk()->json('id'));
        $mpesa = ReceivingAccount::create(['establishment_id' => $this->establishment->id, 'code' => 'MP', 'method' => 'mpesa', 'name' => 'Conta de ensaio']);
        $payment = $this->command('payment', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'method' => 'mpesa', 'amount' => '200',
            'account_id' => $mpesa->id, 'external_reference' => 'MESA-001'])->assertOk()->json('payment_id');
        $this->close($account)->assertConflict();
        $this->command('verify', ['payment_id' => $payment, 'verified' => 1, 'evidence' => 'Recebimento externo sintético'])->assertOk();

        $this->command('adjust', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'kind' => 'return', 'line_id' => $sale->lines->first()->id,
            'quantity' => '1', 'physical_state' => 'not_used'] + $this->approval())->assertOk()->assertJsonPath('credit_cents', 10000);
        $this->close($account)->assertConflict();
        $refund = $this->command('refund', ['payment_id' => $payment, 'version' => $sale->fresh()->version, 'amount' => '100'] + $this->approval())->assertOk()->json('refund_id');
        $this->close($account)->assertConflict();
        $this->command('confirm-refund', ['refund_id' => $refund, 'external_reference' => 'DEV-001', 'evidence' => 'Saída verificada no extrato', 'sent' => 1])->assertOk();
        $this->close($account)->assertOk();
    }

    public function test_pages_render_tables_account_and_sale_origin(): void
    {
        $this->openCash();
        $account = $this->openTable(0, 2);
        $item = $this->addItem($account, '2');
        $this->get(route('pos.tables'))->assertOk()->assertSee('Mesa 1')->assertSee('Ocupada')->assertSee('Mesa 2')->assertSee('Livre')->assertSee('Por cobrar: 200,00 MZN');
        $this->get(route('pos.tables.show', $account->id))->assertOk()->assertSee('Mesa 1 + Mesa 3')->assertSee('Confirmar venda dos itens selecionados')
            ->assertSee('name="quantities['.$item->id.']"', false)->assertSee('Adicionar consumo');
        $sale = $this->sell($account, [$item->id => '1'])->assertOk()->json('id');
        $this->get(route('pos.sales.show', $sale))->assertOk()->assertSee('atendimento #'.$account->id.' · Mesa 1 + Mesa 3');
        $this->assertSame(1, DB::table('audit_events')->where('action', 'pos.table.sold')->count());
    }
}
