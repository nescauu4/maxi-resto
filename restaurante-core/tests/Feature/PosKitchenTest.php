<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Device;
use App\Models\Hall;
use App\Models\KitchenTicket;
use App\Models\KitchenTicketLine;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\RestaurantTable;
use App\Models\Sale;
use App\Models\ServiceAccount;
use App\Models\ServiceItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class PosKitchenTest extends FoundationTestCase
{
    private User $cashier;

    private User $manager;

    private User $cook;

    private Device $pos;

    private Device $kds;

    private string $posSecret;

    private string $kdsSecret;

    private Product $dish;

    private Product $drink;

    /** @var Collection<int, RestaurantTable> */
    private Collection $tables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cashier = $this->user();
        $this->manager = $this->user('manager');
        $this->cook = $this->user('kitchen');
        $this->posSecret = Str::random(64);
        $this->kdsSecret = Str::random(64);
        $this->pos = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'POS01', 'name' => 'POS de ensaio', 'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', $this->posSecret)]);
        $this->kds = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'KDS01', 'name' => 'KDS de ensaio', 'kind' => 'KDS', 'active' => true, 'credential_hash' => hash('sha256', $this->kdsSecret)]);
        $hall = Hall::create(['establishment_id' => $this->establishment->id, 'code' => 'S01', 'name' => 'Salão principal']);
        $this->tables = collect([1, 2])->map(fn ($n) => RestaurantTable::create(['establishment_id' => $this->establishment->id, 'hall_id' => $hall->id, 'code' => 'M0'.$n, 'name' => 'Mesa '.$n, 'capacity' => 4]));
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'CAT', 'name' => 'Ensaio']);
        [$this->dish, $this->drink] = collect([['P01', 'Prato de ensaio', '100'], ['B01', 'Sumo de ensaio', '50']])->map(function ($row) use ($category) {
            $product = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => $row[0], 'name' => $row[1], 'base_unit' => 'un', 'active' => true, 'pos_enabled' => true, 'version' => 1]);
            ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $product->id, 'version' => 1, 'unit_price' => $row[2], 'valid_from' => now()->subMinute()]);

            return $product;
        })->all();
        $this->asCashier();
    }

    private function asCashier(): void
    {
        $this->signedIn($this->cashier)->withSession(['pos_terminal' => ['id' => $this->pos->id, 'fingerprint' => $this->pos->credential_hash]]);
    }

    private function asCook(bool $bound = true): void
    {
        $this->signedIn($this->cook);
        if ($bound) {
            $this->withSession(['kds_display' => ['id' => $this->kds->id, 'fingerprint' => $this->kds->credential_hash]]);
        }
    }

    private function command(string $operation, array $data = []): TestResponse
    {
        return $this->postJson(route('pos.command', $operation), $data + ['command_key' => (string) Str::uuid()]);
    }

    private function kitchen(string $operation, KitchenTicket $ticket, array $data = []): TestResponse
    {
        return $this->postJson(route('kds.command', $operation), $data + ['ticket_id' => $ticket->id, 'version' => $ticket->fresh()->version, 'command_key' => (string) Str::uuid()]);
    }

    private function approval(): array
    {
        return ['manager_username' => $this->manager->username, 'manager_password' => $this->password, 'reason' => 'Operação autorizada em ensaio'];
    }

    private function openTable(int $index = 0): ServiceAccount
    {
        return ServiceAccount::findOrFail($this->command('table-open', ['tables' => [$this->tables[$index]->id]])->assertOk()->json('id'));
    }

    private function addItem(ServiceAccount $account, Product $product, string $quantity): ServiceItem
    {
        return ServiceItem::findOrFail($this->command('table-item', ['account_id' => $account->id, 'version' => $account->fresh()->version,
            'product_id' => $product->id, 'quantity' => $quantity, 'note' => $product->is($this->dish) ? 'Sem picante' : null])->assertOk()->json('item_id'));
    }

    private function send(ServiceAccount $account, array $quantities): TestResponse
    {
        return $this->command('table-send', ['account_id' => $account->id, 'version' => $account->fresh()->version, 'quantities' => $quantities]);
    }

    private function cancel(ServiceAccount $account, ServiceItem $item, string $quantity): TestResponse
    {
        return $this->command('table-cancel-item', ['account_id' => $account->id, 'version' => $account->fresh()->version, 'item_id' => $item->id,
            'quantity' => $quantity, 'physical_state' => 'not_used'] + $this->approval());
    }

    private function deliver(KitchenTicket $ticket): TestResponse
    {
        return $this->command('kitchen-deliver', ['ticket_id' => $ticket->id, 'version' => $ticket->fresh()->version]);
    }

    public function test_sent_items_reach_the_kds_once_and_follow_the_preparation_states(): void
    {
        $account = $this->openTable();
        $dish = $this->addItem($account, $this->dish, '3');
        $drink = $this->addItem($account, $this->drink, '2');
        $first = KitchenTicket::findOrFail($this->send($account, [$dish->id => '2', $drink->id => '0'])->assertOk()->assertJsonPath('number', 1)->json('kitchen_ticket_id'));
        $this->assertSame('2.000000', $dish->fresh()->sent_quantity);
        $this->assertSame('0.000000', $drink->fresh()->sent_quantity);
        $this->assertSame(['Prato de ensaio'], $first->lines->pluck('name')->all());
        $this->assertSame('Mesa 1', $first->label);
        $this->send($account, [$dish->id => '2'])->assertConflict();
        $this->send($account, [$dish->id => '0'])->assertUnprocessable();
        $second = KitchenTicket::findOrFail($this->send($account, [$dish->id => '1'])->assertOk()->assertJsonPath('number', 2)->json('kitchen_ticket_id'));
        $this->get(route('pos.tables.show', $account))->assertOk()->assertSee('Enviar para a cozinha')->assertSee('Pedido 2')->assertSee('Por preparar')
            ->assertSee('Na cozinha 3')->assertDontSee('Entregue');

        $this->asCook(bound: false);
        $this->get(route('kds.index'))->assertOk()->assertSee('Vincular o ecrã de cozinha');
        $this->post(route('kds.bind'), ['display_secret' => $this->posSecret])->assertUnprocessable();
        $this->post(route('kds.bind'), ['display_secret' => $this->kdsSecret])->assertRedirect(route('kds.index'));
        $this->get(route('kds.index'))->assertOk()->assertSee('#1')->assertSee('Mesa 1')->assertSee('Sem picante')->assertDontSee('Sumo de ensaio');
        $this->get(route('kds.board'))->assertOk()->assertSee('data-kds-events="t'.$first->id.' t'.$second->id.'"', false);

        $this->kitchen('ready', $first)->assertConflict();
        $version = $first->fresh()->version;
        $this->kitchen('start', $first)->assertOk()->assertJsonPath('state', 'preparing')->assertJsonPath('stock_posted', false);
        // A second cook working from the same screen state changes nothing.
        $this->kitchen('start', $first, ['version' => $version])->assertConflict();
        $this->kitchen('ready', $first)->assertOk()->assertJsonPath('state', 'ready');
        $first->refresh();
        $this->assertSame([$this->cook->id, $this->cook->id, $this->kds->id, $this->kds->id], [$first->started_by, $first->ready_by, $first->started_device_id, $first->ready_device_id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'kds.ticket.started', 'actor_id' => $this->cook->id, 'target_id' => $first->id]);

        $this->asCashier();
        $this->get(route('pos.tables'))->assertOk()->assertSee('1 pronto na cozinha');
        $this->deliver($second)->assertConflict();
        $this->deliver($first)->assertOk()->assertJsonPath('state', 'delivered');
        $this->assertSame($this->cashier->id, $first->fresh()->delivered_by);
        // The cashier sees what is already at the table apart from what is still in the kitchen.
        $this->get(route('pos.tables.show', $account))->assertOk()->assertSee('Entregue 2')->assertSee('Na cozinha 1');

        $this->command('open', ['opening' => '1000'] + $this->approval())->assertOk();
        $sale = Sale::findOrFail($this->command('table-sell', ['account_id' => $account->id, 'version' => $account->fresh()->version,
            'quantities' => [$dish->id => '3', $drink->id => '2']])->assertOk()->json('id'));
        $this->command('payment', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'method' => 'cash', 'amount' => '400', 'tendered' => '400'])->assertOk();
        // Paid is not served: the second ticket is still in the kitchen.
        $this->command('table-close', ['account_id' => $account->id, 'version' => $account->fresh()->version])->assertConflict();

        $this->asCook();
        $this->kitchen('start', $second)->assertOk();
        $this->kitchen('ready', $second)->assertOk();
        $this->asCashier();
        $this->deliver($second)->assertOk();
        $this->get(route('pos.tables.show', $account))->assertOk()->assertSee('Entregue 3')->assertDontSee('Na cozinha');
        $this->command('table-close', ['account_id' => $account->id, 'version' => $account->fresh()->version])->assertOk();
        $this->assertSame(0, DB::table('sale_lines')->where('sale_id', $sale->id)->whereNull('service_item_id')->count());
    }

    public function test_kitchen_and_pos_access_stay_separate(): void
    {
        $account = $this->openTable();
        $dish = $this->addItem($account, $this->dish, '1');
        $ticket = KitchenTicket::findOrFail($this->send($account, [$dish->id => '1'])->assertOk()->json('kitchen_ticket_id'));
        $this->get(route('kds.index'))->assertForbidden();
        $this->kitchen('start', $ticket)->assertForbidden();

        $this->asCook(bound: false);
        $this->kitchen('start', $ticket)->assertForbidden();
        $this->asCook();
        $this->command('table-send', ['account_id' => $account->id, 'version' => $account->fresh()->version, 'quantities' => [$dish->id => '1']])->assertForbidden();
        $this->get(route('pos.tables'))->assertForbidden();

        $this->kds->update(['credential_hash' => hash('sha256', Str::random(64))]);
        $this->get(route('kds.index'))->assertOk()->assertSee('A vinculação anterior já não é válida');
        $this->get(route('kds.board'))->assertForbidden();
        $this->kitchen('start', $ticket)->assertForbidden();
        $this->assertSame('pending', $ticket->fresh()->state);
    }

    public function test_cancelling_sent_items_keeps_the_kitchen_history(): void
    {
        $account = $this->openTable();
        $dish = $this->addItem($account, $this->dish, '3');
        $ticket = KitchenTicket::findOrFail($this->send($account, [$dish->id => '2'])->assertOk()->json('kitchen_ticket_id'));
        $this->cancel($account, $dish, '1')->assertOk()->assertJsonPath('sent_cancelled', '0');
        $this->assertSame('0.000000', $ticket->lines()->first()->cancelled_quantity);
        $this->cancel($account, $dish, '1')->assertOk()->assertJsonPath('sent_cancelled', '1');
        $this->assertSame(['pending', '1.000000', '1.000000'], [$ticket->fresh()->state, $ticket->lines()->first()->cancelled_quantity, $dish->fresh()->sent_quantity]);

        $this->asCook();
        $this->get(route('kds.board'))->assertOk()->assertSee('Cancelado')->assertSee('data-kds-events="t'.$ticket->id.' c'.$ticket->lines()->first()->id.':1.000000"', false);
        $this->kitchen('start', $ticket)->assertOk();

        $this->asCashier();
        $this->cancel($account, $dish, '1')->assertOk()->assertJsonPath('sent_cancelled', '1');
        $ticket->refresh();
        $this->assertSame(['cancelled', $this->cashier->id], [$ticket->state, $ticket->cancelled_by]);
        $this->assertSame(1, KitchenTicketLine::count());
        $this->assertDatabaseHas('service_item_cancellations', ['service_item_id' => $dish->id, 'sent_quantity' => '1.000000']);
        $this->get(route('pos.tables.show', $account))->assertOk()->assertSee('(já enviado à cozinha)')->assertSee('Cancelado');

        $this->asCook();
        $this->get(route('kds.index'))->assertOk()->assertSee('não preparar');
        $this->kitchen('ready', $ticket)->assertConflict();
        $this->asCashier();
        $this->command('table-close', ['account_id' => $account->id, 'version' => $account->fresh()->version])->assertOk();
    }

    public function test_transferred_sent_items_follow_the_destination_table(): void
    {
        $source = $this->openTable(0);
        $target = $this->openTable(1);
        $dish = $this->addItem($source, $this->dish, '2');
        $ticket = KitchenTicket::findOrFail($this->send($source, [$dish->id => '2'])->assertOk()->json('kitchen_ticket_id'));
        $copy = $this->command('table-transfer', ['account_id' => $source->id, 'version' => $source->fresh()->version, 'target_account_id' => $target->id,
            'quantities' => [$dish->id => '1']] + $this->approval())->assertOk()->json('moved.0.1');
        $copy = ServiceItem::findOrFail($copy);
        $this->assertSame(['1.000000', '1.000000'], [$dish->fresh()->sent_quantity, $copy->sent_quantity]);
        $moved = $ticket->lines()->where('service_item_id', $copy->id)->firstOrFail();
        $this->assertSame(['1.000000', 'Transferido para Mesa 2'], [$moved->quantity, $moved->transfer_note]);
        $this->assertTrue($target->fresh()->awaitsKitchen());

        $this->cancel($source, $dish, '1')->assertOk()->assertJsonPath('sent_cancelled', '1');
        $this->assertSame('pending', $ticket->fresh()->state);
        $this->assertFalse($source->fresh()->awaitsKitchen());
        $this->command('table-close', ['account_id' => $source->id, 'version' => $source->fresh()->version])->assertOk();
        $this->get(route('pos.tables.show', $target))->assertOk()->assertSee('Pedido 1')->assertSee('Transferido para Mesa 2');

        $this->asCook();
        $this->get(route('kds.board'))->assertOk()->assertSee('Transferido para Mesa 2');
        $this->kitchen('start', $ticket)->assertOk();
        $this->kitchen('ready', $ticket)->assertOk();
        $this->asCashier();
        $this->deliver($ticket)->assertOk();
        $this->assertFalse($target->fresh()->awaitsKitchen());
        $this->get(route('pos.tables.show', $target))->assertOk()->assertSee('Entregue 1')->assertDontSee('Na cozinha');
    }
}
