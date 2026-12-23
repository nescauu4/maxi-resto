<?php

namespace Tests\Feature;

use App\Actions\Erp\Reports;
use App\Models\Category;
use App\Models\Device;
use App\Models\Hall;
use App\Models\KitchenTicket;
use App\Models\PosOrderLine;
use App\Models\Product;
use App\Models\ProductionBatch;
use App\Models\ProductionOrder;
use App\Models\ProductPrice;
use App\Models\RecipeVersion;
use App\Models\RestaurantTable;
use App\Models\Sale;
use App\Models\ServiceAccount;
use App\Models\ServiceItem;
use App\Models\ShortageCase;
use App\Models\StockBalance;
use App\Models\StockIssue;
use App\Models\StockLocation;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class ErpRecipesTest extends FoundationTestCase
{
    private User $stock;

    private User $manager;

    private User $cook;

    private User $cashier;

    private Device $pos;

    private Device $kds;

    private StockLocation $warehouse;

    private StockLocation $kitchen;

    private RestaurantTable $table;

    /** @var array<string, Product> */
    private array $products = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = $this->user('stock');
        $this->manager = $this->user('manager');
        $this->cook = $this->user('kitchen');
        $this->cashier = $this->user();
        $this->pos = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'POS01', 'name' => 'POS de ensaio', 'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $this->kds = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'KDS01', 'name' => 'KDS de ensaio', 'kind' => 'KDS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $this->warehouse = StockLocation::create(['establishment_id' => $this->establishment->id, 'code' => 'ARM', 'name' => 'Armazém', 'kind' => 'warehouse']);
        $this->kitchen = StockLocation::create(['establishment_id' => $this->establishment->id, 'code' => 'COZ', 'name' => 'Cozinha', 'kind' => 'kitchen']);
        $hall = Hall::create(['establishment_id' => $this->establishment->id, 'code' => 'S01', 'name' => 'Salão principal']);
        $this->table = RestaurantTable::create(['establishment_id' => $this->establishment->id, 'hall_id' => $hall->id, 'code' => 'M01', 'name' => 'Mesa 1', 'capacity' => 4]);
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'CAT', 'name' => 'Ensaio']);
        foreach ([
            ['I01', 'Carne', 'kg', true, null, false], ['E01', 'Embalagem', 'un', true, null, false], ['B01', 'Refrigerante', 'un', true, '60', true],
            ['P02', 'Hambúrguer', 'un', false, '300', true], ['P03', 'Molho da casa', 'kg', true, '400', true],
        ] as [$code, $name, $unit, $tracked, $price, $sold]) {
            $this->products[$code] = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => $code, 'name' => $name,
                'base_unit' => $unit, 'active' => true, 'pos_enabled' => $sold, 'version' => 1, 'stock_tracked' => $tracked, 'stock_location_id' => $this->kitchen->id]);
            if ($price) {
                ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $this->products[$code]->id, 'version' => 1, 'unit_price' => $price, 'valid_from' => now()->subMinute()]);
            }
        }
    }

    private function erp(User $user, string $operation, array $data = []): TestResponse
    {
        return $this->signedIn($user)->postJson(route('erp.command', $operation), $data + ['command_key' => (string) Str::uuid()]);
    }

    private function pos(string $operation, array $data = []): TestResponse
    {
        return $this->signedIn($this->cashier)->withSession(['pos_terminal' => ['id' => $this->pos->id, 'fingerprint' => $this->pos->credential_hash]])
            ->postJson(route('pos.command', $operation), $data + ['command_key' => (string) Str::uuid()]);
    }

    private function kds(string $operation, KitchenTicket $ticket, array $data = []): TestResponse
    {
        return $this->signedIn($this->cook)->withSession(['kds_display' => ['id' => $this->kds->id, 'fingerprint' => $this->kds->credential_hash]])
            ->postJson(route('kds.command', $operation), $data + ['ticket_id' => $ticket->id, 'version' => $ticket->fresh()->version, 'command_key' => (string) Str::uuid()]);
    }

    private function approval(string $reason = 'Autorizado em ensaio'): array
    {
        return ['manager_username' => $this->manager->username, 'manager_password' => $this->password, 'reason' => $reason];
    }

    private function opening(string $code, string $quantity, string $cost, ?StockLocation $location = null): void
    {
        $this->erp($this->stock, 'entry', ['origin' => 'opening', 'product_id' => $this->products[$code]->id, 'location_id' => ($location ?? $this->kitchen)->id,
            'quantity' => $quantity, 'unit_cost' => $cost] + $this->approval('Inventário de abertura'))->assertOk();
    }

    private function activateStock(): void
    {
        $this->erp($this->manager, 'stock-activate', ['current_password' => $this->password])->assertOk();
    }

    /** @param  list<array{0: string, 1: string, 2?: string, 3?: string}>  $components */
    private function recipe(string $code, string $yield, array $components): RecipeVersion
    {
        $rows = array_map(fn ($row) => ['product_id' => $this->products[$row[0]]->id, 'quantity' => $row[1], 'basis' => $row[2] ?? 'gross', 'loss_percent' => $row[3] ?? ''], $components);
        $recipe = RecipeVersion::findOrFail($this->erp($this->stock, 'recipe-save', ['product_id' => $this->products[$code]->id, 'yield_quantity' => $yield, 'components' => $rows])->assertOk()->json('id'));
        $this->erp($this->stock, 'recipe-activate', ['recipe_id' => $recipe->id, 'version' => $recipe->fresh()->version])->assertOk();

        return $recipe->fresh();
    }

    private function balance(string $code, ?StockLocation $location = null): string
    {
        return (string) StockBalance::where('product_id', $this->products[$code]->id)->where('location_id', ($location ?? $this->kitchen)->id)->sum('quantity');
    }

    private function openTable(): ServiceAccount
    {
        return ServiceAccount::findOrFail($this->pos('table-open', ['tables' => [$this->table->id]])->assertOk()->json('id'));
    }

    private function addItem(ServiceAccount $account, string $code, string $quantity): ServiceItem
    {
        return ServiceItem::findOrFail($this->pos('table-item', ['account_id' => $account->id, 'version' => $account->fresh()->version,
            'product_id' => $this->products[$code]->id, 'quantity' => $quantity])->assertOk()->json('item_id'));
    }

    private function send(ServiceAccount $account, ServiceItem $item, string $quantity): KitchenTicket
    {
        return KitchenTicket::findOrFail($this->pos('table-send', ['account_id' => $account->id, 'version' => $account->fresh()->version,
            'quantities' => [$item->id => $quantity]])->assertOk()->json('kitchen_ticket_id'));
    }

    private function settleAndClose(ServiceAccount $account, array $extra = []): TestResponse
    {
        $this->pos('open', ['opening' => '1000'] + $this->approval());
        $quantities = $account->items()->get()->filter(fn (ServiceItem $item) => $item->remaining()->isPositive())->mapWithKeys(fn ($item) => [$item->id => (string) $item->remaining()])->all();
        if ($quantities) {
            $sale = Sale::findOrFail($this->pos('table-sell', ['account_id' => $account->id, 'version' => $account->fresh()->version, 'quantities' => $quantities])->assertOk()->json('id'));
            $amount = number_format($sale->total_cents / 100, 2, '.', '');
            $this->pos('payment', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'method' => 'cash', 'amount' => $amount, 'tendered' => $amount])->assertOk();
        }

        return $this->pos('table-close', ['account_id' => $account->id, 'version' => $account->fresh()->version] + $extra);
    }

    public function test_confirmed_preparation_consumes_the_recipe_once_and_ready_or_delivered_do_not_repeat(): void
    {
        $this->opening('I01', '5', '400');
        $this->opening('E01', '50', '2');
        $this->recipe('P02', '1', [['I01', '0.150'], ['E01', '1']]);
        $account = $this->openTable();
        $item = $this->addItem($account, 'P02', '2');
        $ticket = $this->send($account, $item, '2');

        // Before the explicit cut-off nothing is consumed retroactively.
        $this->kds('start', $ticket)->assertOk()->assertJsonPath('stock_posted', false);
        $this->assertSame(0, StockIssue::count());

        $this->erp($this->stock, 'stock-activate', ['current_password' => $this->password])->assertForbidden();
        $this->activateStock();
        $this->erp($this->manager, 'stock-activate', ['current_password' => $this->password])->assertConflict();
        $second = $this->send($account, $item = $this->addItem($account, 'P02', '2'), '2');
        $this->kds('start', $second)->assertOk()->assertJsonPath('stock_posted', true)->assertJsonPath('stock_cost_cents', 12400);
        $this->kds('start', $second)->assertConflict();
        $this->kds('ready', $second)->assertOk();
        $this->pos('kitchen-deliver', ['ticket_id' => $second->id, 'version' => $second->fresh()->version])->assertOk();

        // TS-35: 2 × (0,150 kg + 1 embalagem) = 0,300 kg and 2 un, once.
        $this->assertSame(2, StockIssue::count());
        $this->assertEquals(4.7, $this->balance('I01'));
        $this->assertEquals(48, $this->balance('E01'));
        $this->assertSame(2, StockMovement::where('kind', 'consumption')->count());
        $issue = StockIssue::where('product_id', $this->products['I01']->id)->sole();
        $this->assertSame(['kitchen_line', '2.000000', '0.300000', 12000], [$issue->source_type, $issue->basis_quantity, $issue->quantity, $issue->cost_cents]);

        // Handing the table over does not consume the kitchen portions again; the first ticket stays before the cut-off.
        $this->kds('ready', $ticket)->assertOk();
        $this->pos('kitchen-deliver', ['ticket_id' => $ticket->id, 'version' => $ticket->fresh()->version])->assertOk();
        $this->settleAndClose($account)->assertOk();
        $this->assertSame(2, StockIssue::count());

        // ERP-F: 4 portions sold, only 2 left stock — the margin is provisional, never definitive.
        $today = CarbonImmutable::now('Africa/Maputo');
        $row = collect(collect(app(Reports::class)->build('vendas', $this->establishment->id, $today, $today))->keyBy('key')['vendas.produtos']['rows'])->keyBy(0)['P02 · Hambúrguer'];
        $this->assertSame(['4', 120000, 0, 0, 120000, 12400, 'Provisório'], array_slice($row, 1, 7));
    }

    public function test_net_recipes_round_units_up_and_a_shortage_needs_the_manager(): void
    {
        $this->opening('I01', '0.2', '400');
        $this->recipe('P02', '2', [['I01', '0.150', 'net', '25'], ['E01', '1']]);
        $this->activateStock();
        $account = $this->openTable();
        $ticket = $this->send($account, $this->addItem($account, 'P02', '3'), '3');

        // 3 hambúrgueres from a yield of 2: carne 0,150 / 0,75 × 3 / 2 = 0,3 kg; embalagens 1,5 → 2 un. Nothing is posted on refusal.
        $this->kds('start', $ticket)->assertConflict()->assertJsonFragment(['message' => 'Stock insuficiente — Carne: faltam 0,1 kg; Embalagem: faltam 2 un. Registar a falta exige autorização do gerente.']);
        $this->assertSame(['pending', 0], [$ticket->fresh()->state, StockMovement::where('kind', 'consumption')->count()]);

        $this->kds('start', $ticket, $this->approval('Falta confirmada na cozinha'))->assertOk()->assertJsonPath('stock_provisional', true);
        $this->assertSame([2, '0.100000', '2.000000'], [ShortageCase::count(), ShortageCase::where('product_id', $this->products['I01']->id)->value('quantity'),
            ShortageCase::where('product_id', $this->products['E01']->id)->value('quantity')]);
        $this->assertEquals(-0.1, $this->balance('I01'));
        $this->assertDatabaseHas('pos_approvals', ['operation' => 'stock_shortage', 'approver_id' => $this->manager->id]);
    }

    public function test_cancelling_prepared_food_returns_only_what_was_not_used(): void
    {
        $this->opening('I01', '5', '400');
        $this->opening('E01', '50', '2');
        $this->recipe('P02', '1', [['I01', '0.150'], ['E01', '1']]);
        $this->activateStock();
        $account = $this->openTable();
        $item = $this->addItem($account, 'P02', '3');
        $ticket = $this->send($account, $item, '3');
        $this->kds('start', $ticket)->assertOk();
        $this->assertEquals(4.55, $this->balance('I01'));

        $cancel = fn (string $quantity, string $state) => $this->pos('table-cancel-item', ['account_id' => $account->id, 'version' => $account->fresh()->version,
            'item_id' => $item->id, 'quantity' => $quantity, 'physical_state' => $state, 'destination' => $state === 'used' ? 'Deitado fora' : null] + $this->approval());
        $cancel('1', 'not_used')->assertOk()->assertJsonPath('stock_returned', '1.150000');
        $this->assertEquals(4.7, $this->balance('I01'));
        $this->assertEquals(48, $this->balance('E01'));
        $cancel('1', 'used')->assertOk()->assertJsonPath('stock_returned', '0');
        $this->assertEquals(4.7, $this->balance('I01'));
        $this->assertSame(2, StockMovement::where('kind', 'reversal')->count());
        $this->assertSame('0.150000', StockIssue::where('product_id', $this->products['I01']->id)->value('reversed_quantity'));

        // ERP-F: the one portion sold carries the cost of the kitchen exits less what went back; the portion
        // cancelled after use stays in the product's cost, and the margin is definitive.
        $this->kds('ready', $ticket)->assertOk();
        $this->pos('kitchen-deliver', ['ticket_id' => $ticket->id, 'version' => $ticket->fresh()->version])->assertOk();
        $this->settleAndClose($account)->assertOk();
        $today = CarbonImmutable::now('Africa/Maputo');
        $tables = collect(app(Reports::class)->build('vendas', $this->establishment->id, $today, $today))->keyBy('key');
        $row = collect($tables['vendas.produtos']['rows'])->keyBy(0)['P02 · Hambúrguer'];
        $this->assertSame(['1', 30000, 0, 0, 30000, 12400, 'Definitivo', 17600], array_slice($row, 1, 8));
    }

    public function test_stock_products_leave_once_on_handover_and_counter_sales_consume_at_confirmation(): void
    {
        $this->opening('B01', '10', '20');
        $this->opening('I01', '5', '400');
        $this->opening('E01', '50', '2');
        $this->recipe('P02', '1', [['I01', '0.150'], ['E01', '1']]);
        $this->activateStock();
        $account = $this->openTable();
        $this->addItem($account, 'B01', '3');
        $this->addItem($account, 'P02', '1');
        $this->assertEquals(10, $this->balance('B01'));
        $this->settleAndClose($account)->assertOk()->assertJsonPath('stock_cost_cents', 6000 + 6200);
        $this->assertEquals(7, $this->balance('B01'));
        $this->assertEquals(4.85, $this->balance('I01'));
        $this->assertSame(1, StockMovement::where('kind', 'dispatch')->count());

        $order = $this->pos('order')->assertOk()->json('id');
        $this->pos('line', ['order_id' => $order, 'version' => 1, 'product_id' => $this->products['B01']->id, 'quantity' => '8'])->assertOk();
        $this->pos('confirm', ['order_id' => $order, 'version' => 2])->assertConflict();
        $this->assertEquals(7, $this->balance('B01'));
        $this->pos('line', ['order_id' => $order, 'version' => 2, 'product_id' => $this->products['B01']->id, 'quantity' => '2',
            'line_id' => PosOrderLine::where('pos_order_id', $order)->value('id')])->assertOk();
        $key = (string) Str::uuid();
        $first = $this->pos('confirm', ['order_id' => $order, 'version' => 3, 'command_key' => $key])->assertOk()->json();
        $this->assertEquals($first, $this->pos('confirm', ['order_id' => $order, 'version' => 3, 'command_key' => $key])->assertOk()->json());
        $this->assertEquals(5, $this->balance('B01'));
    }

    public function test_production_for_stock_consumes_parcels_once_and_the_sale_takes_the_finished_product(): void
    {
        $this->opening('I01', '5', '400');
        $this->opening('E01', '50', '2');
        $this->recipe('P03', '1', [['I01', '0.5']]);
        $this->erp($this->cook, 'production-plan', ['product_id' => $this->products['P02']->id, 'location_id' => $this->kitchen->id, 'planned_quantity' => '10'])
            ->assertUnprocessable()->assertJsonValidationErrors('product_id');
        $order = ProductionOrder::findOrFail($this->erp($this->cook, 'production-plan', ['product_id' => $this->products['P03']->id, 'location_id' => $this->kitchen->id,
            'planned_quantity' => '10'])->assertOk()->json('id'));
        $this->assertSame(0, StockMovement::where('kind', 'consumption')->count());

        // TS-36: the same parcel retried with the same key consumes once; a stale version changes nothing.
        $data = ['order_id' => $order->id, 'version' => $order->fresh()->version, 'quantity' => '6', 'command_key' => (string) Str::uuid()];
        $first = $this->erp($this->cook, 'production-confirm', $data)->assertOk()->assertJsonPath('cost_cents', 120000)->json();
        $this->assertEquals($first, $this->erp($this->cook, 'production-confirm', $data)->assertOk()->json());
        $this->erp($this->cook, 'production-confirm', ['command_key' => (string) Str::uuid()] + $data)->assertConflict();
        $this->erp($this->cook, 'production-confirm', ['order_id' => $order->id, 'version' => $order->fresh()->version, 'quantity' => '5'])->assertConflict();
        $this->erp($this->cook, 'production-confirm', ['order_id' => $order->id, 'version' => $order->fresh()->version, 'quantity' => '4'])->assertOk();
        $this->assertSame(2, ProductionBatch::count());
        $this->assertEquals(0, $this->balance('I01'));

        [$a, $b] = ProductionBatch::orderBy('sequence')->get()->all();
        $this->erp($this->cook, 'production-complete', ['order_id' => $order->id, 'version' => $order->fresh()->version, 'batch_id' => $a->id, 'good_quantity' => '5.5'])
            ->assertUnprocessable()->assertJsonValidationErrors('manager_username');
        // 01:30 in Maputo: the UTC date is already yesterday, so it is no longer a valid expiry for what comes out.
        $this->travelTo(now()->addDay()->setTime(23, 30));
        $this->erp($this->cook, 'production-complete', ['order_id' => $order->id, 'version' => $order->fresh()->version, 'batch_id' => $a->id, 'good_quantity' => '6', 'expires_at' => now()->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors(['expires_at' => 'Um lote vencido não entra como stock utilizável.']);
        $this->erp($this->cook, 'production-complete', ['order_id' => $order->id, 'version' => $order->fresh()->version, 'batch_id' => $a->id, 'good_quantity' => '6', 'expires_at' => now('Africa/Maputo')->toDateString()])->assertOk();
        $this->erp($this->cook, 'production-complete', ['order_id' => $order->id, 'version' => $order->fresh()->version, 'batch_id' => $b->id, 'good_quantity' => '4'])
            ->assertOk()->assertJsonPath('state', 'completed');
        $lot = StockLot::where('origin', 'production')->where('production_batch_id', $a->id)->sole();
        $this->assertSame(['200.000000', 'OP-'.$order->id.'-1'], [$lot->unit_cost, $lot->lot_code]);
        $this->assertEquals(10, $this->balance('P03'));

        // TS-37: selling 3 kg of the produced sauce takes 3 from the finished product, never the ingredients again.
        $this->activateStock();
        $account = $this->openTable();
        $this->addItem($account, 'P03', '3');
        $this->settleAndClose($account)->assertOk()->assertJsonPath('stock_cost_cents', 60000);
        $this->assertEquals(7, $this->balance('P03'));
        $this->assertEquals(0, $this->balance('I01'));
        $this->assertSame(2, StockMovement::where('kind', 'consumption')->count());
    }

    public function test_cancelled_production_keeps_the_consumption_as_an_explicit_loss(): void
    {
        $this->opening('I01', '5', '400');
        $this->recipe('P03', '1', [['I01', '0.5']]);
        $order = ProductionOrder::findOrFail($this->erp($this->cook, 'production-plan', ['product_id' => $this->products['P03']->id, 'location_id' => $this->kitchen->id,
            'planned_quantity' => '4'])->assertOk()->json('id'));
        $this->erp($this->cook, 'production-confirm', ['order_id' => $order->id, 'version' => $order->fresh()->version, 'quantity' => '2'])->assertOk();
        $this->erp($this->cook, 'production-close', ['order_id' => $order->id, 'version' => $order->fresh()->version, 'reason' => 'Equipamento avariado'])
            ->assertUnprocessable()->assertJsonValidationErrors('manager_username');
        $this->erp($this->cook, 'production-close', ['order_id' => $order->id, 'version' => $order->fresh()->version] + $this->approval('Equipamento avariado'))
            ->assertOk()->assertJsonPath('state', 'cancelled');

        // TS-44: nothing returns to stock; the parcel shows the loss and its cost.
        $this->assertEquals(4, $this->balance('I01'));
        $this->assertEquals(0, $this->balance('P03'));
        $batch = ProductionBatch::sole();
        $this->assertSame(['completed', '0.000000', '2.000000', 40000], [$batch->state, $batch->good_quantity, $batch->loss_quantity, $batch->cost_cents]);
        $this->assertStringStartsWith('Ordem encerrada', $batch->loss_reason);
        $this->assertSame(0, StockMovement::where('kind', 'reversal')->count());
    }

    public function test_recipe_versions_are_immutable_once_active_and_history_keeps_its_version(): void
    {
        $this->opening('I01', '5', '400');
        $this->opening('E01', '50', '2');
        $first = $this->recipe('P02', '1', [['I01', '0.150'], ['E01', '1']]);
        $this->erp($this->stock, 'recipe-save', ['recipe_id' => $first->id, 'version' => $first->version, 'yield_quantity' => '1',
            'components' => [['product_id' => $this->products['I01']->id, 'quantity' => '0.2', 'basis' => 'gross']]])->assertConflict();
        $this->erp($this->stock, 'recipe-save', ['product_id' => $this->products['P02']->id, 'yield_quantity' => '1',
            'components' => [['product_id' => $this->products['P02']->id, 'quantity' => '1', 'basis' => 'gross']]])->assertUnprocessable()->assertJsonValidationErrors('components.0.product_id');
        $this->erp($this->stock, 'recipe-save', ['product_id' => $this->products['P02']->id, 'yield_quantity' => '1',
            'components' => [['product_id' => $this->products['I01']->id, 'quantity' => '1', 'basis' => 'net', 'loss_percent' => '100']]])->assertUnprocessable()->assertJsonValidationErrors('components.0.loss_percent');
        $this->erp($this->cook, 'recipe-copy', ['recipe_id' => $first->id])->assertForbidden();

        $this->activateStock();
        $account = $this->openTable();
        $this->kds('start', $this->send($account, $this->addItem($account, 'P02', '1'), '1'))->assertOk();

        // TS-43: a new version changes future consumption only.
        $draft = RecipeVersion::findOrFail($this->erp($this->stock, 'recipe-copy', ['recipe_id' => $first->id])->assertOk()->json('id'));
        $this->erp($this->stock, 'recipe-save', ['recipe_id' => $draft->id, 'version' => $draft->version, 'yield_quantity' => '1',
            'components' => [['product_id' => $this->products['I01']->id, 'quantity' => '0.2', 'basis' => 'gross'], ['product_id' => $this->products['E01']->id, 'quantity' => '1', 'basis' => 'gross']]])->assertOk();
        $this->erp($this->stock, 'recipe-activate', ['recipe_id' => $draft->id, 'version' => $draft->fresh()->version])->assertOk();
        $this->assertSame(['retired', 'active', 2], [$first->fresh()->state, $draft->fresh()->state, $draft->fresh()->number]);
        $this->assertSame('0.150000', $first->components()->where('product_id', $this->products['I01']->id)->value('quantity'));
        $this->kds('start', $this->send($account, $this->addItem($account, 'P02', '1'), '1'))->assertOk();
        $this->assertSame([[$first->id, '0.150000'], [$draft->id, '0.200000']], StockIssue::where('product_id', $this->products['I01']->id)->orderBy('id')
            ->get()->map(fn ($issue) => [$issue->recipe_version_id, $issue->quantity])->all());

        $this->signedIn($this->stock)->get(route('erp.recipes.show', $this->products['P02']->id))->assertOk()->assertSee('Versão 2')->assertSee('Substituída')->assertSee('0,15');
        $this->signedIn($this->cook)->get(route('erp.production'))->assertOk();
        $this->signedIn($this->cashier)->get(route('erp.recipes'))->assertForbidden();
    }
}
