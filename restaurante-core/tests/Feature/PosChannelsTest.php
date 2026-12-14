<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DeliveryZone;
use App\Models\Device;
use App\Models\KitchenTicket;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Sale;
use App\Models\ServiceAccount;
use App\Models\ServiceItem;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class PosChannelsTest extends FoundationTestCase
{
    private User $cashier;

    private User $manager;

    private User $cook;

    private Device $pos;

    private Device $kds;

    private Product $dish;

    private DeliveryZone $centre;

    private DeliveryZone $outskirts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cashier = $this->user();
        $this->manager = $this->user('manager');
        $this->cook = $this->user('kitchen');
        $this->pos = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'POS01', 'name' => 'POS', 'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $this->kds = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'KDS01', 'name' => 'KDS', 'kind' => 'KDS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'CAT', 'name' => 'Ensaio']);
        $this->dish = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => 'P01', 'name' => 'Prato de ensaio', 'base_unit' => 'un', 'active' => true, 'pos_enabled' => true, 'version' => 1]);
        ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $this->dish->id, 'version' => 1, 'unit_price' => '100', 'valid_from' => now()->subMinute()]);
        $this->centre = DeliveryZone::create(['establishment_id' => $this->establishment->id, 'code' => 'Z01', 'name' => 'Centro', 'fee_cents' => 15000, 'active' => true]);
        $this->outskirts = DeliveryZone::create(['establishment_id' => $this->establishment->id, 'code' => 'Z02', 'name' => 'Periferia', 'fee_cents' => 25000, 'active' => true]);
        $this->asCashier();
    }

    private function asCashier(): void
    {
        $this->signedIn($this->cashier)->withSession(['pos_terminal' => ['id' => $this->pos->id, 'fingerprint' => $this->pos->credential_hash]]);
    }

    private function command(string $operation, array $data = []): TestResponse
    {
        return $this->postJson(route('pos.command', $operation), $data + ['command_key' => (string) Str::uuid()]);
    }

    private function onAccount(string $operation, ServiceAccount $account, array $data = []): TestResponse
    {
        return $this->command($operation, ['account_id' => $account->id, 'version' => $account->fresh()->version] + $data);
    }

    private function approval(): array
    {
        return ['manager_username' => $this->manager->username, 'manager_password' => $this->password, 'reason' => 'Operação autorizada em ensaio'];
    }

    private function openOrder(array $data): ServiceAccount
    {
        return ServiceAccount::findOrFail($this->command('channel-open', $data)->assertOk()->json('id'));
    }

    private function addDish(ServiceAccount $account, string $quantity = '2'): ServiceItem
    {
        return ServiceItem::findOrFail($this->onAccount('table-item', $account, ['product_id' => $this->dish->id, 'quantity' => $quantity])->assertOk()->json('item_id'));
    }

    /** Sells everything still unresolved and pays it in cash. */
    private function sellAndPay(ServiceAccount $account): Sale
    {
        $quantities = $account->fresh()->items->filter(fn ($item) => $item->remaining()->isPositive())
            ->mapWithKeys(fn ($item) => [$item->id => (string) $item->remaining()->strippedOfTrailingZeros()])->all();
        $sale = Sale::findOrFail($this->onAccount('table-sell', $account, ['quantities' => $quantities])->assertOk()->json('id'));
        $amount = number_format($sale->total_cents / 100, 2, '.', '');
        $this->command('payment', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'method' => 'cash', 'amount' => $amount, 'tendered' => $amount])->assertOk();

        return $sale;
    }

    private function cookReady(KitchenTicket $ticket): void
    {
        $this->signedIn($this->cook)->withSession(['kds_display' => ['id' => $this->kds->id, 'fingerprint' => $this->kds->credential_hash]]);
        foreach (['start', 'ready'] as $operation) {
            $this->postJson(route('kds.command', $operation), ['ticket_id' => $ticket->id, 'version' => $ticket->fresh()->version, 'command_key' => (string) Str::uuid()])->assertOk();
        }
        $this->asCashier();
    }

    public function test_takeaway_is_paid_prepared_and_picked_up(): void
    {
        $this->command('channel-open', ['channel' => 'takeaway'])->assertUnprocessable();
        $account = $this->openOrder(['channel' => 'takeaway', 'customer_name' => 'Ana', 'expected_at' => '12:30']);
        $this->assertSame(['takeaway', 'Takeaway T-'.$account->id.' · Ana', '12:30'], [$account->channel, $account->label(), $account->expected_at->timezone('Africa/Maputo')->format('H:i')]);
        $dish = $this->addDish($account);
        $ticket = KitchenTicket::findOrFail($this->onAccount('table-send', $account, ['quantities' => [$dish->id => '2']])->assertOk()->json('kitchen_ticket_id'));
        $this->assertSame('Takeaway T-'.$account->id.' · Ana', $ticket->label);
        $this->assertSame('received', $account->fresh()->stage());

        $this->onAccount('table-close', $account)->assertConflict();
        $this->onAccount('table-add', $account, ['table_id' => 1])->assertConflict();
        $this->onAccount('channel-pickup', $account)->assertConflict();
        $this->command('open', ['opening' => '1000'] + $this->approval())->assertOk();
        $this->sellAndPay($account);
        // Paid, but the kitchen has not finished.
        $this->onAccount('channel-pickup', $account)->assertConflict();
        $this->cookReady($ticket);
        $this->assertSame('ready', $account->fresh()->stage());
        $this->get(route('pos.channels'))->assertOk()->assertSee('T-'.$account->id)->assertSee('Pronto');

        $this->onAccount('channel-pickup', $account)->assertOk()->assertJsonPath('fulfilment', 'picked_up');
        $account->refresh();
        $this->assertSame(['closed', 'picked_up', $this->cashier->id], [$account->state, $account->fulfilment, $account->fulfilled_by]);
        $this->assertSame(['delivered', $this->cashier->id], [$ticket->fresh()->state, $ticket->fresh()->delivered_by]);
        $this->get(route('pos.channels'))->assertOk()->assertSee('Levantado às');
        $this->get(route('pos.tables'))->assertOk()->assertDontSee('T-'.$account->id);
    }

    public function test_delivery_needs_address_zone_and_payment_before_dispatch(): void
    {
        $this->command('channel-open', ['channel' => 'delivery', 'customer_name' => 'Bento'])->assertUnprocessable()
            ->assertJsonValidationErrors(['contact', 'address', 'delivery_zone_id']);
        $this->centre->update(['active' => false]);
        $base = ['channel' => 'delivery', 'customer_name' => 'Bento', 'contact' => '840000000', 'address' => 'Rua de ensaio, 10'];
        $this->command('channel-open', $base + ['delivery_zone_id' => $this->centre->id])->assertConflict();
        $this->centre->update(['active' => true]);
        $account = $this->openOrder($base + ['delivery_zone_id' => $this->centre->id]);
        $fee = $account->items()->where('kind', 'delivery_fee')->sole();
        $this->assertSame([15000, null, 'Taxa de entrega · Centro'], [$fee->total_cents, $fee->product_id, $fee->name]);
        $this->assertTrue($fee->unsent()->isZero());

        $this->onAccount('channel-update', $account, $base + ['delivery_zone_id' => $this->outskirts->id, 'courier' => 'Carlos'])->assertOk()->assertJsonPath('fee_cents', 25000);
        $this->assertSame('1.000000', $fee->fresh()->cancelled_quantity);
        $this->assertDatabaseHas('service_item_cancellations', ['service_item_id' => $fee->id, 'destination' => 'Zona de entrega alterada']);
        $this->addDish($account, '1');

        $this->onAccount('channel-dispatch', $account, ['courier' => 'Carlos'])->assertConflict();
        $this->command('open', ['opening' => '1000'] + $this->approval())->assertOk();
        $sale = $this->sellAndPay($account);
        $this->assertSame(35000, $sale->total_cents);
        $this->assertNull($sale->lines()->where('name', 'Taxa de entrega · Periferia')->sole()->product_id);
        $this->onAccount('channel-update', $account, $base + ['delivery_zone_id' => $this->centre->id])->assertConflict();
        $this->onAccount('channel-dispatch', $account, ['courier' => ''])->assertUnprocessable();
        $this->onAccount('channel-dispatch', $account, ['courier' => 'Carlos'])->assertOk()->assertJsonPath('fulfilment', 'dispatched');
        $this->onAccount('table-item', $account, ['product_id' => $this->dish->id, 'quantity' => '1'])->assertConflict();
        $this->get(route('pos.tables.show', $account))->assertOk()->assertSee('Confirmar entrega ao cliente')->assertSee('Rua de ensaio, 10');

        $this->onAccount('channel-deliver', $account)->assertOk();
        $account->refresh();
        $this->assertSame(['closed', 'delivered', 'Carlos'], [$account->state, $account->fulfilment, $account->courier]);
        $this->onAccount('channel-fail', $account, ['failure_reason' => 'Cliente ausente'])->assertConflict();
    }

    public function test_failed_delivery_keeps_the_payment_for_a_manual_refund(): void
    {
        $this->command('open', ['opening' => '1000'] + $this->approval())->assertOk();
        $account = $this->openOrder(['channel' => 'delivery', 'customer_name' => 'Celia', 'contact' => '840000001', 'address' => 'Av. de ensaio', 'delivery_zone_id' => $this->centre->id]);
        $this->addDish($account, '1');
        $sale = $this->sellAndPay($account);
        $this->onAccount('channel-dispatch', $account, ['courier' => 'Carlos'])->assertOk();
        $this->onAccount('channel-fail', $account, ['failure_reason' => 'x'])->assertUnprocessable();
        $this->onAccount('channel-fail', $account, ['failure_reason' => 'Cliente ausente no endereço'])->assertOk();
        $this->assertSame(['closed', 'failed', 'Cliente ausente no endereço'], [$account->fresh()->state, $account->fresh()->fulfilment, $account->fresh()->failure_reason]);
        $this->assertSame(25000, $sale->fresh()->netPaid());
        $this->assertDatabaseCount('payment_refunds', 0);
    }

    public function test_cancelling_an_order_needs_approval_and_no_money_kept(): void
    {
        $account = $this->openOrder(['channel' => 'takeaway', 'customer_name' => 'Dora']);
        $dish = $this->addDish($account, '2');
        $ticket = KitchenTicket::findOrFail($this->onAccount('table-send', $account, ['quantities' => [$dish->id => '2']])->assertOk()->json('kitchen_ticket_id'));
        $this->onAccount('channel-cancel', $account, ['physical_state' => 'not_used'])->assertUnprocessable();
        $this->onAccount('channel-cancel', $account, ['physical_state' => 'not_used'] + $this->approval())->assertOk()->assertJsonPath('fulfilment', 'cancelled');
        $this->assertSame(['closed', '2.000000', 'cancelled'], [$account->fresh()->state, $dish->fresh()->cancelled_quantity, $ticket->fresh()->state]);

        $this->command('open', ['opening' => '1000'] + $this->approval())->assertOk();
        $paid = $this->openOrder(['channel' => 'takeaway', 'customer_name' => 'Eva']);
        $this->addDish($paid, '1');
        $this->sellAndPay($paid);
        $this->onAccount('channel-cancel', $paid, ['physical_state' => 'not_used'] + $this->approval())->assertConflict();
        $this->assertSame('open', $paid->fresh()->state);
    }

    public function test_zones_are_managed_in_adm_with_their_fee(): void
    {
        $admin = $this->user('admin');
        $this->signedIn($admin);
        $data = ['code' => 'z03', 'name' => 'Matola', 'fee' => '180.50', 'active' => 1, 'reason' => 'Nova zona de entrega', 'current_password' => $this->password];
        $this->post('/adm/installation/zones', $data)->assertRedirect();
        $zone = DeliveryZone::where('code', 'Z03')->sole();
        $this->assertSame(18050, $zone->fee_cents);
        $this->post('/adm/installation/zones', ['code' => 'Z04', 'fee' => '1,5'] + $data)->assertSessionHasErrors('fee');
        $this->get('/adm/installation/zones')->assertOk()->assertSee('180,50 MZN');
        $this->signedIn($this->cashier);
        $this->get('/adm/installation/zones')->assertForbidden();
    }
}
