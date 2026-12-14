<?php

namespace Tests\Feature;

use App\Actions\Pos\CashRegister;
use App\Actions\Pos\Corrections;
use App\Actions\Pos\Orders;
use App\Actions\Pos\Payments;
use App\Actions\Pos\TableService;
use App\Models\Category;
use App\Models\Device;
use App\Models\Establishment;
use App\Models\Hall;
use App\Models\KitchenTicket;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ReceivingAccount;
use App\Models\RestaurantTable;
use App\Models\Sale;
use App\Models\ServiceAccount;
use App\Models\ServiceItem;
use App\Models\User;
use App\Support\PosTerminal;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PosConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    private Establishment $establishment;

    private User $first;

    private User $second;

    private string $password;

    private Device $one;

    private Device $two;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessSeeder::class);
        $this->establishment = Establishment::create(['code' => 'RACE', 'name' => 'Concorrência de ensaio']);
        $this->password = Str::random(32);
        $this->first = $this->operator('first');
        $this->second = $this->operator('second');
        $this->one = $this->device('POS01');
        $this->two = $this->device('POS02');
    }

    private function operator(string $username): User
    {
        $user = User::factory()->create(['establishment_id' => $this->establishment->id, 'username' => $username, 'password' => $this->password]);
        foreach (['cashier', 'manager'] as $role) {
            DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => DB::table('roles')->where('code', $role)->value('id'), 'establishment_id' => $this->establishment->id]);
        }

        return $user;
    }

    private function device(string $code): Device
    {
        return Device::create(['establishment_id' => $this->establishment->id, 'code' => $code, 'name' => $code,
            'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
    }

    private function terminal(Device $device): PosTerminal
    {
        return new PosTerminal($device->id, $device->credential_hash);
    }

    private function opening(User $actor): array
    {
        return ['opening' => '1000', 'manager_username' => $actor->username, 'manager_password' => $this->password, 'reason' => 'Ensaio concorrente', 'command_key' => (string) Str::uuid()];
    }

    private function worker(User $actor, Device $device, string $action, array $data): array
    {
        return ['actor_id' => $actor->id, 'device_id' => $device->id, 'fingerprint' => $device->credential_hash, 'action' => $action, 'data' => $data];
    }

    private function race(array $inputs): array
    {
        $processes = [];
        DB::beginTransaction();
        DB::table('establishments')->where('id', $this->establishment->id)->lockForUpdate()->first();
        try {
            foreach ($inputs as $input) {
                $process = new Process([PHP_BINARY, base_path('tests/Support/pos-worker.php')], base_path(),
                    ['APP_ENV' => 'testing', 'BCRYPT_ROUNDS' => '4'], json_encode($input, JSON_THROW_ON_ERROR), 15);
                $process->start();
                $processes[] = $process;
            }
            $deadline = microtime(true) + 10;
            foreach ($processes as $process) {
                while (! str_contains($process->getOutput(), '"ready":true') && $process->isRunning() && microtime(true) < $deadline) {
                    usleep(10000);
                }
                $this->assertStringContainsString('"ready":true', $process->getOutput(), $process->getErrorOutput());
                // Each worker has reached a real database connection while the parent holds the write barrier.
                $this->assertStringNotContainsString('"status":', $process->getOutput());
            }
            DB::commit();
            $connections = [];
            $results = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
                $lines = array_values(array_filter(explode("\n", trim($process->getOutput()))));
                $connections[] = json_decode($lines[0], true, flags: JSON_THROW_ON_ERROR)['connection'];
                $results[] = json_decode($lines[1], true, flags: JSON_THROW_ON_ERROR);
            }
            $this->assertCount(count($inputs), array_unique($connections));

            return $results;
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
        }
    }

    private function sale(): Sale
    {
        app(CashRegister::class)->open($this->first, $this->terminal($this->one), $this->opening($this->first));
        app(CashRegister::class)->open($this->second, $this->terminal($this->two), $this->opening($this->second));
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'CAT', 'name' => 'Ensaio']);
        $product = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => 'P01',
            'name' => 'Produto de ensaio', 'base_unit' => 'un', 'active' => true, 'pos_enabled' => true, 'version' => 1]);
        ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $product->id,
            'version' => 1, 'unit_price' => '600', 'valid_from' => now()->subMinute()]);
        $action = app(Orders::class);
        $order = $action->create($this->first, $this->terminal($this->one), ['command_key' => (string) Str::uuid()]);
        $action->line($this->first, $this->terminal($this->one), ['command_key' => (string) Str::uuid(), 'order_id' => $order['id'], 'version' => 1, 'product_id' => $product->id, 'quantity' => '1']);
        $sale = $action->confirm($this->first, $this->terminal($this->one), ['command_key' => (string) Str::uuid(), 'order_id' => $order['id'], 'version' => 2]);

        return Sale::findOrFail($sale['id']);
    }

    public function test_two_connections_cannot_open_same_terminal_twice(): void
    {
        $results = $this->race([
            $this->worker($this->first, $this->one, 'open', $this->opening($this->first)),
            $this->worker($this->second, $this->one, 'open', $this->opening($this->second)),
        ]);
        $codes = array_column($results, 'status');
        sort($codes);
        $this->assertSame([200, 409], $codes);
        $this->assertDatabaseCount('cash_sessions', 1);
        $this->assertDatabaseCount('cash_movements', 1);
        $this->assertDatabaseCount('pos_approvals', 1);
    }

    public function test_two_cashiers_verifying_external_receipts_do_not_overpay_sale(): void
    {
        $sale = $this->sale();
        $account = ReceivingAccount::create(['establishment_id' => $this->establishment->id, 'code' => 'MP', 'method' => 'mpesa', 'name' => 'Ensaio']);
        $payments = [];
        foreach ([[$this->first, $this->one], [$this->second, $this->two]] as [$actor, $device]) {
            $payments[] = app(Payments::class)->record($actor, $this->terminal($device), ['command_key' => (string) Str::uuid(),
                'sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'method' => 'mpesa', 'amount' => '600',
                'account_id' => $account->id, 'external_reference' => 'REF'.$actor->id])['payment_id'];
        }
        $results = $this->race([
            $this->worker($this->first, $this->one, 'verify', ['command_key' => (string) Str::uuid(), 'payment_id' => $payments[0], 'verified' => 1, 'evidence' => 'Recebimento verificado']),
            $this->worker($this->second, $this->two, 'verify', ['command_key' => (string) Str::uuid(), 'payment_id' => $payments[1], 'verified' => 1, 'evidence' => 'Recebimento verificado']),
        ]);
        $this->assertSame([200, 200], array_column($results, 'status'));
        $this->assertSame(60000, $sale->fresh()->paid_cents);
        $this->assertSame(1, PaymentAttempt::where('state', 'confirmed')->count());
        $this->assertSame(1, PaymentAttempt::where('state', 'divergent')->count());
        $this->assertSame('120000', (string) PaymentAttempt::sum('amount_cents'));
    }

    public function test_simultaneous_retry_records_cash_once(): void
    {
        $sale = $this->sale();
        $data = ['command_key' => (string) Str::uuid(), 'sale_id' => $sale->id, 'version' => 1, 'method' => 'cash', 'amount' => '600', 'tendered' => '700'];
        $input = $this->worker($this->first, $this->one, 'payment', $data);
        $results = $this->race([$input, $input]);
        $this->assertSame([200, 200], array_column($results, 'status'));
        $this->assertEquals($results[0]['result'], $results[1]['result']);
        $this->assertDatabaseCount('payment_attempts', 1);
        $this->assertDatabaseCount('cash_movements', 3);
        $this->assertSame(60000, $sale->fresh()->paid_cents);
        $this->assertDatabaseHas('payment_attempts', ['change_cents' => 10000]);
    }

    private function refundablePayment(): PaymentAttempt
    {
        $sale = $this->sale();
        $result = app(Payments::class)->record($this->first, $this->terminal($this->one), [
            'command_key' => (string) Str::uuid(), 'sale_id' => $sale->id, 'version' => $sale->version,
            'method' => 'cash', 'amount' => '600', 'tendered' => '600',
        ]);
        app(Corrections::class)->adjust($this->first, $this->terminal($this->one), [
            'command_key' => (string) Str::uuid(), 'sale_id' => $sale->id, 'version' => $sale->fresh()->version,
            'kind' => 'cancel', 'physical_state' => 'not_used', 'manager_username' => $this->first->username,
            'manager_password' => $this->password, 'reason' => 'Cancelamento sintético para concorrência',
        ]);

        return PaymentAttempt::findOrFail($result['payment_id']);
    }

    public function test_two_cashiers_cannot_refund_same_received_amount_twice(): void
    {
        $payment = $this->refundablePayment();
        $data = ['payment_id' => $payment->id, 'version' => $payment->sale->version, 'amount' => '600', 'cash_handed' => 1,
            'manager_username' => $this->first->username, 'manager_password' => $this->password, 'reason' => 'Reembolso sintético concorrente'];
        $results = $this->race([
            $this->worker($this->first, $this->one, 'refund', $data + ['command_key' => (string) Str::uuid()]),
            $this->worker($this->second, $this->two, 'refund', $data + ['command_key' => (string) Str::uuid()]),
        ]);
        $codes = array_column($results, 'status');
        sort($codes);
        $this->assertSame([200, 409], $codes);
        $this->assertDatabaseCount('payment_refunds', 1);
        $this->assertSame(60000, $payment->fresh()->refunded_cents);
        $this->assertSame(1, DB::table('cash_movements')->where('kind', 'refund')->count());
        $this->assertSame(0, $payment->sale->fresh()->credit());
    }

    public function test_concurrent_retry_of_refund_returns_original_without_second_cash_exit(): void
    {
        $payment = $this->refundablePayment();
        $data = ['command_key' => (string) Str::uuid(), 'payment_id' => $payment->id, 'version' => $payment->sale->version,
            'amount' => '600', 'cash_handed' => 1, 'manager_username' => $this->first->username,
            'manager_password' => $this->password, 'reason' => 'Repetição sintética de reembolso'];
        $input = $this->worker($this->first, $this->one, 'refund', $data);
        $results = $this->race([$input, $input]);
        $this->assertSame([200, 200], array_column($results, 'status'));
        $this->assertEquals($results[0]['result'], $results[1]['result']);
        $this->assertDatabaseCount('payment_refunds', 1);
        $this->assertSame(1, DB::table('cash_movements')->where('kind', 'refund')->count());
    }

    /** Two open service accounts; the first has three units of one product. */
    private function tableAccounts(): array
    {
        app(CashRegister::class)->open($this->first, $this->terminal($this->one), $this->opening($this->first));
        app(CashRegister::class)->open($this->second, $this->terminal($this->two), $this->opening($this->second));
        $hall = Hall::create(['establishment_id' => $this->establishment->id, 'code' => 'S01', 'name' => 'Sala']);
        $tables = collect(['M01', 'M02'])->map(fn ($code) => RestaurantTable::create(['establishment_id' => $this->establishment->id, 'hall_id' => $hall->id, 'code' => $code, 'name' => $code]));
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'CAT', 'name' => 'Ensaio']);
        $product = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => 'P01',
            'name' => 'Produto de ensaio', 'base_unit' => 'un', 'active' => true, 'pos_enabled' => true, 'version' => 1]);
        ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $product->id, 'version' => 1, 'unit_price' => '100', 'valid_from' => now()->subMinute()]);
        $service = app(TableService::class);
        $accounts = $tables->map(fn ($table) => $service->open($this->first, $this->terminal($this->one), ['command_key' => (string) Str::uuid(), 'tables' => [$table->id]])['id']);
        $service->item($this->first, $this->terminal($this->one), ['command_key' => (string) Str::uuid(), 'account_id' => $accounts[0], 'version' => 1, 'product_id' => $product->id, 'quantity' => '3']);

        return [ServiceAccount::findOrFail($accounts[0]), ServiceAccount::findOrFail($accounts[1])];
    }

    public function test_two_terminals_cannot_open_the_same_table_twice(): void
    {
        $hall = Hall::create(['establishment_id' => $this->establishment->id, 'code' => 'S01', 'name' => 'Sala']);
        $table = RestaurantTable::create(['establishment_id' => $this->establishment->id, 'hall_id' => $hall->id, 'code' => 'M01', 'name' => 'Mesa 1']);
        $results = $this->race([
            $this->worker($this->first, $this->one, 'table-open', ['command_key' => (string) Str::uuid(), 'tables' => [$table->id]]),
            $this->worker($this->second, $this->two, 'table-open', ['command_key' => (string) Str::uuid(), 'tables' => [$table->id]]),
        ]);
        $codes = array_column($results, 'status');
        sort($codes);
        $this->assertSame([200, 409], $codes);
        $this->assertDatabaseCount('service_accounts', 1);
        $this->assertSame(1, DB::table('service_account_tables')->whereNull('released_at')->count());
    }

    public function test_two_cashiers_cannot_sell_the_same_table_items_twice(): void
    {
        [$account] = $this->tableAccounts();
        $item = ServiceItem::firstOrFail();
        $data = ['account_id' => $account->id, 'version' => $account->version, 'quantities' => [$item->id => '3']];
        $results = $this->race([
            $this->worker($this->first, $this->one, 'table-sell', $data + ['command_key' => (string) Str::uuid()]),
            $this->worker($this->second, $this->two, 'table-sell', $data + ['command_key' => (string) Str::uuid()]),
        ]);
        $codes = array_column($results, 'status');
        sort($codes);
        $this->assertSame([200, 409], $codes);
        $this->assertSame(1, Sale::count());
        $this->assertSame('3.000000', $item->fresh()->sold_quantity);
        $this->assertSame(30000, Sale::firstOrFail()->total_cents);
    }

    public function test_concurrent_retry_of_transfer_moves_quantity_once(): void
    {
        [$source, $target] = $this->tableAccounts();
        $item = ServiceItem::firstOrFail();
        $data = ['command_key' => (string) Str::uuid(), 'account_id' => $source->id, 'version' => $source->version, 'target_account_id' => $target->id,
            'quantities' => [$item->id => '2'], 'manager_username' => $this->first->username, 'manager_password' => $this->password, 'reason' => 'Transferência sintética concorrente'];
        $input = $this->worker($this->first, $this->one, 'table-transfer', $data);
        $results = $this->race([$input, $input]);
        $this->assertSame([200, 200], array_column($results, 'status'));
        $this->assertEquals($results[0]['result'], $results[1]['result']);
        $this->assertSame('2.000000', $item->fresh()->transferred_quantity);
        $this->assertSame(1, ServiceItem::where('service_account_id', $target->id)->count());
        $this->assertSame(30000, ServiceItem::all()->sum(fn ($line) => $line->remainingCents()));
    }

    public function test_two_cooks_start_the_same_kitchen_ticket_once(): void
    {
        [$account] = $this->tableAccounts();
        $item = ServiceItem::firstOrFail();
        $ticket = app(TableService::class)->send($this->first, $this->terminal($this->one), ['command_key' => (string) Str::uuid(),
            'account_id' => $account->id, 'version' => $account->fresh()->version, 'quantities' => [$item->id => '3']])['kitchen_ticket_id'];
        $display = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'KDS01', 'name' => 'KDS01',
            'kind' => 'KDS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $cooks = collect(['cook1', 'cook2'])->map(function ($username) {
            $cook = User::factory()->create(['establishment_id' => $this->establishment->id, 'username' => $username, 'password' => $this->password]);
            DB::table('role_user')->insert(['user_id' => $cook->id, 'role_id' => DB::table('roles')->where('code', 'kitchen')->value('id'), 'establishment_id' => $this->establishment->id]);

            return $cook;
        });
        $data = ['ticket_id' => $ticket, 'version' => 1];
        $results = $this->race($cooks->map(fn ($cook) => $this->worker($cook, $display, 'kds-start', $data + ['command_key' => (string) Str::uuid()]) + ['kind' => 'KDS'])->all());
        $codes = array_column($results, 'status');
        sort($codes);
        $this->assertSame([200, 409], $codes);
        $started = KitchenTicket::findOrFail($ticket);
        $this->assertSame(['preparing', 2], [$started->state, $started->version]);
        $this->assertContains($started->started_by, $cooks->pluck('id')->all());
        $this->assertSame(1, DB::table('audit_events')->where('action', 'kds.ticket.started')->count());
    }
}
