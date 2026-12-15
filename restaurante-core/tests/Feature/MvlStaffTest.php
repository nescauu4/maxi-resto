<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Device;
use App\Models\Establishment;
use App\Models\Hall;
use App\Models\KitchenTicket;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\RestaurantTable;
use App\Models\Sale;
use App\Models\ServiceAccount;
use App\Models\ServiceItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class MvlStaffTest extends FoundationTestCase
{
    private User $waiter;

    private User $otherWaiter;

    private User $cashier;

    private User $manager;

    private User $cook;

    private Device $pos;

    private Device $kds;

    private RestaurantTable $table;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->waiter = $this->user('waiter');
        $this->otherWaiter = $this->user('waiter');
        $this->cashier = $this->user();
        $this->manager = $this->user('manager');
        $this->cook = $this->user('kitchen');
        $this->pos = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'POS01', 'name' => 'POS de ensaio', 'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $this->kds = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'KDS01', 'name' => 'KDS de ensaio', 'kind' => 'KDS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $hall = Hall::create(['establishment_id' => $this->establishment->id, 'code' => 'S01', 'name' => 'Salão principal']);
        $this->table = RestaurantTable::create(['establishment_id' => $this->establishment->id, 'hall_id' => $hall->id, 'code' => 'M01', 'name' => 'Mesa 1', 'capacity' => 4]);
        RestaurantTable::create(['establishment_id' => $this->establishment->id, 'hall_id' => $hall->id, 'code' => 'M02', 'name' => 'Mesa 2', 'capacity' => 2]);
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'CAT', 'name' => 'Ensaio']);
        $this->product = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => 'P02', 'name' => 'Hambúrguer', 'base_unit' => 'un', 'active' => true, 'pos_enabled' => true, 'version' => 1]);
        ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $this->product->id, 'version' => 1, 'unit_price' => '300', 'valid_from' => now()->subMinute()]);
    }

    private function mvl(User $user, string $operation, array $data = []): TestResponse
    {
        return $this->signedIn($user)->postJson(route('mvl.command', $operation), $data + ['command_key' => (string) Str::uuid()]);
    }

    private function pos(string $operation, array $data = []): TestResponse
    {
        return $this->signedIn($this->cashier)->withSession(['pos_terminal' => ['id' => $this->pos->id, 'fingerprint' => $this->pos->credential_hash]])
            ->postJson(route('pos.command', $operation), $data + ['command_key' => (string) Str::uuid()]);
    }

    private function kds(string $operation, KitchenTicket $ticket): TestResponse
    {
        return $this->signedIn($this->cook)->withSession(['kds_display' => ['id' => $this->kds->id, 'fingerprint' => $this->kds->credential_hash]])
            ->postJson(route('kds.command', $operation), ['ticket_id' => $ticket->id, 'version' => $ticket->fresh()->version, 'command_key' => (string) Str::uuid()]);
    }

    private function version(ServiceAccount $account): array
    {
        return ['account_id' => $account->id, 'version' => $account->fresh()->version];
    }

    public function test_a_waiter_serves_a_table_from_the_phone_and_forwards_the_bill_without_charging(): void
    {
        $this->signedIn($this->waiter)->get(route('mvl.index'))->assertOk()->assertSee('Mesa 1')->assertSee('Tocar para abrir');
        $account = ServiceAccount::findOrFail($this->mvl($this->waiter, 'table-open', ['table_id' => $this->table->id])->assertOk()->assertJsonPath('resumed', false)->json('id'));
        // A second waiter tapping the same table resumes the same service; no second account.
        $this->mvl($this->otherWaiter, 'table-open', ['table_id' => $this->table->id])->assertOk()->assertJsonPath('id', $account->id)->assertJsonPath('resumed', true);
        $this->assertSame(1, ServiceAccount::count());

        $key = (string) Str::uuid();
        $item = ['product_id' => $this->product->id, 'quantity' => '2', 'note' => 'Sem cebola', 'command_key' => $key] + $this->version($account);
        $first = $this->mvl($this->waiter, 'table-item', $item)->assertOk()->json();
        // The phone lost the answer and repeats the same attempt: same result, one item.
        $this->assertEquals($first, $this->mvl($this->waiter, 'table-item', $item)->assertOk()->json());
        $this->assertSame(1, ServiceItem::count());
        $line = ServiceItem::sole();
        $this->signedIn($this->waiter)->get(route('mvl.tables.show', $account->id))->assertOk()->assertSee('Por enviar 2')->assertSee('Sem cebola')->assertSee('Enviar para a cozinha');

        $ticket = KitchenTicket::findOrFail($this->mvl($this->waiter, 'table-send', ['quantities' => [$line->id => '2']] + $this->version($account))->assertOk()->json('kitchen_ticket_id'));
        $this->kds('start', $ticket)->assertOk();
        $this->kds('ready', $ticket)->assertOk();
        $this->signedIn($this->waiter)->get(route('mvl.index'))->assertSee('1 pronto para levar');
        $this->signedIn($this->waiter)->get(route('mvl.tables.live', $account->id))->assertOk()->assertSee('Pronto')->assertSee('Levei à mesa');
        $this->mvl($this->waiter, 'kitchen-deliver', ['ticket_id' => $ticket->id, 'version' => $ticket->fresh()->version, 'account_id' => $account->id])->assertOk()->assertJsonPath('state', 'delivered');
        $this->mvl($this->otherWaiter, 'kitchen-deliver', ['ticket_id' => $ticket->id, 'version' => $ticket->version, 'account_id' => $account->id])->assertConflict();

        // The bill request is a notice: repeated, it keeps the first author; no sale, no payment.
        $this->mvl($this->waiter, 'bill-request', $this->version($account))->assertOk()->assertJsonPath('repeated', false);
        $this->mvl($this->otherWaiter, 'bill-request', $this->version($account))->assertOk()->assertJsonPath('repeated', true)->assertJsonPath('requested_by', $this->waiter->id);
        $this->assertSame([0, 0], [Sale::count(), PaymentAttempt::count()]);
        $this->assertSame($this->waiter->id, $account->fresh()->bill_requested_by);
        $this->signedIn($this->cashier)->withSession(['pos_terminal' => ['id' => $this->pos->id, 'fingerprint' => $this->pos->credential_hash]])
            ->get(route('pos.tables.show', $account->id))->assertOk()->assertSee('Conta pedida pelo MVL')->assertSee($this->waiter->name);

        // The cash desk charges; the request is answered and a later one can be made for what is left.
        $this->pos('open', ['opening' => '1000', 'manager_username' => $this->manager->username, 'manager_password' => $this->password, 'reason' => 'Abertura de ensaio'])->assertOk();
        $this->pos('table-sell', ['quantities' => [$line->id => '1']] + $this->version($account))->assertOk();
        $this->assertFalse($account->fresh()->billPending());
        $this->mvl($this->waiter, 'bill-request', $this->version($account))->assertOk()->assertJsonPath('repeated', false);
    }

    public function test_a_waiter_cannot_receive_money_or_reach_other_restaurants(): void
    {
        $account = ServiceAccount::findOrFail($this->mvl($this->waiter, 'table-open', ['table_id' => $this->table->id])->assertOk()->json('id'));
        $this->mvl($this->waiter, 'table-item', ['product_id' => $this->product->id, 'quantity' => '1'] + $this->version($account))->assertOk();
        $line = ServiceItem::sole();

        // TS-24: no payment or sale operation exists on the MVL, and the POS refuses the waiter.
        foreach (['payment', 'table-sell', 'table-close', 'verify'] as $operation) {
            $this->mvl($this->waiter, $operation, ['quantities' => [$line->id => '1'], 'method' => 'cash', 'amount' => '300'] + $this->version($account))->assertNotFound();
        }
        $this->signedIn($this->waiter)->postJson(route('pos.command', 'table-sell'), ['quantities' => [$line->id => '1'], 'command_key' => (string) Str::uuid()] + $this->version($account))->assertForbidden();
        $this->assertSame([0, 0], [Sale::count(), PaymentAttempt::count()]);
        // Cancelling needs the manager present (PG-08).
        $this->mvl($this->waiter, 'table-cancel-item', ['item_id' => $line->id, 'quantity' => '1', 'physical_state' => 'not_used'] + $this->version($account))
            ->assertUnprocessable()->assertJsonValidationErrors('manager_username');

        $this->signedIn($this->cook)->get(route('mvl.index'))->assertForbidden();
        $other = Establishment::create(['code' => 'OUT', 'name' => 'Outro restaurante']);
        $stranger = $this->user('waiter', $other);
        $this->signedIn($stranger)->get(route('mvl.tables.show', $account->id))->assertNotFound();
        $this->mvl($stranger, 'table-item', ['product_id' => $this->product->id, 'quantity' => '1'] + $this->version($account))->assertNotFound();
        $this->mvl($stranger, 'table-open', ['table_id' => $this->table->id])->assertNotFound();
        $this->assertSame(1, ServiceItem::count());
        $this->assertGreaterThan(0, DB::table('audit_events')->where('action', 'mvl.operation.denied')->count());
    }
}
