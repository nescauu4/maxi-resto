<?php

namespace Tests\Feature;

use App\Actions\Erp\StockLedger;
use App\Actions\Pos\ExecuteCommand;
use App\Actions\Pos\ManagerApproval;
use App\Models\Category;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\ShortageCase;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\StockLocation;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ErpStockTest extends FoundationTestCase
{
    private User $stock;

    private User $manager;

    private StockLocation $warehouse;

    private StockLocation $bar;

    private Supplier $supplier;

    /** @var array<string, Product> */
    private array $products = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = $this->user('stock');
        $this->manager = $this->user('manager');
        $this->warehouse = StockLocation::create(['establishment_id' => $this->establishment->id, 'code' => 'ARM', 'name' => 'Armazém', 'kind' => 'warehouse']);
        $this->bar = StockLocation::create(['establishment_id' => $this->establishment->id, 'code' => 'BAR', 'name' => 'Bar', 'kind' => 'bar']);
        $this->supplier = Supplier::create(['establishment_id' => $this->establishment->id, 'code' => 'F01', 'name' => 'Fornecedor Ensaio']);
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'ING', 'name' => 'Ingredientes']);
        foreach ([['I01', 'Carne', 'kg', true, true], ['B01', 'Refrigerante', 'un', true, false], ['E01', 'Embalagem', 'un', false, false]] as [$code, $name, $unit, $lot, $expiry]) {
            $this->products[$code] = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => $code, 'name' => $name,
                'base_unit' => $unit, 'active' => true, 'pos_enabled' => false, 'version' => 1, 'stock_tracked' => true, 'lot_tracked' => $lot, 'expiry_required' => $expiry]);
        }
    }

    private function command(User $user, string $operation, array $data = []): TestResponse
    {
        return $this->signedIn($user)->postJson(route('erp.command', $operation), $data + ['command_key' => (string) Str::uuid()]);
    }

    private function approval(string $reason = 'Autorizado em ensaio'): array
    {
        return ['manager_username' => $this->manager->username, 'manager_password' => $this->password, 'reason' => $reason];
    }

    private function quantity(Product $product, ?StockLocation $location = null): string
    {
        return (string) StockBalance::where('product_id', $product->id)->when($location, fn ($q) => $q->where('location_id', $location->id))->sum('quantity');
    }

    private function approvedPurchase(array $lines): PurchaseOrder
    {
        $rows = array_map(fn ($line) => ['product_id' => $this->products[$line[0]]->id, 'quantity' => $line[1], 'unit_cost' => $line[2]], $lines);
        $purchase = PurchaseOrder::findOrFail($this->command($this->stock, 'purchase-save', ['supplier_id' => $this->supplier->id, 'location_id' => $this->warehouse->id,
            'lines' => [...$rows, ['product_id' => '', 'quantity' => '', 'unit_cost' => '']]])->assertOk()->json('id'));
        $this->command($this->stock, 'purchase-submit', ['id' => $purchase->id, 'version' => $purchase->fresh()->version])->assertOk();
        $this->command($this->manager, 'purchase-approve', ['id' => $purchase->id, 'version' => $purchase->fresh()->version, 'current_password' => $this->password])->assertOk();

        return $purchase->fresh();
    }

    private function entry(string $code, string $quantity, ?string $cost, array $extra = []): StockLot
    {
        return StockLot::findOrFail($this->command($this->stock, 'entry', ['origin' => 'opening', 'product_id' => $this->products[$code]->id, 'location_id' => $this->warehouse->id,
            'quantity' => $quantity, 'unit_cost' => $cost] + $extra + $this->approval('Inventário de abertura'))->assertOk()->json('id'));
    }

    private function issue(Product $product, string $quantity, bool $authorised): array
    {
        $data = ['command_key' => (string) Str::uuid()] + ($authorised ? $this->approval('Falta aprovada pelo gerente') : []);

        return app(ExecuteCommand::class)->run($this->stock, null, 'stock.read', 'test.stock.issue', $data, function (int $command) use ($product, $quantity, $authorised, $data) {
            if ($authorised) {
                app(ManagerApproval::class)->consume($this->stock, $command, 'stock_shortage', ['quantity' => $quantity], $data, 'stock.shortage.approve');
            }
            $result = app(StockLedger::class)->issue($this->stock, $command, $product, $this->warehouse->id, $quantity, 'consumption', 'Ensaio TS-39', $authorised);

            return ['type' => 'test', 'id' => 0, 'cost_cents' => $result['cost_cents'], 'provisional' => $result['provisional'], 'shortage_id' => $result['shortage_id']];
        });
    }

    public function test_purchase_needs_manager_approval_and_an_integral_delivery_before_any_stock(): void
    {
        $purchase = $this->approvedPurchase([['B01', '10', '25']]);
        $this->assertSame(['approved', 25000], [$purchase->state, $purchase->total_cents]);
        $this->assertSame(0, StockMovement::count());
        $line = $purchase->lines()->first();
        $receive = fn (string $quantity, ?string $key = null, ?int $version = null) => $this->signedIn($this->stock)->postJson(route('erp.command', 'purchase-receive'), [
            'command_key' => $key ?? (string) Str::uuid(), 'id' => $purchase->id, 'version' => $version ?? $purchase->fresh()->version,
            'document_reference' => 'GUIA-1', 'lines' => [$line->id => ['quantity' => $quantity, 'lot_code' => 'L-REF']]]);

        $receive('6')->assertOk()->assertJsonPath('divergent', true);
        $this->assertSame([0, '0', 'approved', true], [GoodsReceipt::where('state', 'confirmed')->count(), $this->quantity($this->products['B01']), $purchase->fresh()->state, $purchase->fresh()->divergent()]);
        $this->signedIn($this->stock)->get(route('erp.purchases.show', $purchase->id))->assertOk()->assertSee('Divergência por resolver');

        $key = (string) Str::uuid();
        $version = $purchase->fresh()->version;
        $first = $receive('10', $key, $version)->assertOk()->assertJsonPath('divergent', false)->json();
        $this->assertEquals($first, $receive('10', $key, $version)->assertOk()->json());
        $receive('10')->assertConflict();
        $this->assertSame([1, 'received', 1], [GoodsReceipt::where('state', 'confirmed')->count(), $purchase->fresh()->state, StockMovement::count()]);
        $this->assertEquals(10, $this->quantity($this->products['B01'], $this->warehouse));
        $lot = StockLot::sole();
        $this->assertSame(['25.000000', 'L-REF', $this->supplier->id, 'receipt'], [$lot->unit_cost, $lot->lot_code, $lot->supplier_id, $lot->origin]);
        $this->signedIn($this->manager)->get(route('erp.stock'))->assertOk()->assertSee('250,00 MZN');
    }

    public function test_purchase_permissions_and_revisions(): void
    {
        $purchase = PurchaseOrder::findOrFail($this->command($this->stock, 'purchase-save', ['supplier_id' => $this->supplier->id, 'location_id' => $this->warehouse->id,
            'lines' => [['product_id' => $this->products['E01']->id, 'quantity' => '100', 'unit_cost' => '1,5']]])->assertOk()->json('id'));
        $this->command($this->stock, 'purchase-save', ['supplier_id' => $this->supplier->id, 'location_id' => $this->warehouse->id,
            'lines' => [['product_id' => $this->products['E01']->id, 'quantity' => '1.5', 'unit_cost' => '1']]])->assertUnprocessable()->assertJsonValidationErrors('lines.0.quantity');
        $this->command($this->stock, 'purchase-submit', ['id' => $purchase->id, 'version' => $purchase->fresh()->version])->assertOk();
        $this->command($this->stock, 'purchase-approve', ['id' => $purchase->id, 'version' => $purchase->fresh()->version, 'current_password' => $this->password])->assertForbidden();
        $this->command($this->manager, 'purchase-approve', ['id' => $purchase->id, 'version' => $purchase->fresh()->version])->assertUnprocessable();
        $this->command($this->manager, 'purchase-approve', ['id' => $purchase->id, 'version' => $purchase->fresh()->version, 'current_password' => $this->password])->assertOk();
        $this->assertSame([15000, 1], [$purchase->fresh()->approved_snapshot['total_cents'], $purchase->fresh()->approved_revision]);

        $this->command($this->stock, 'purchase-receive', ['id' => $purchase->id, 'version' => $purchase->fresh()->version, 'document_reference' => 'G1',
            'lines' => [$purchase->lines()->sole()->id => ['quantity' => '80']]])->assertOk()->assertJsonPath('divergent', true);
        $this->command($this->stock, 'purchase-reopen', ['id' => $purchase->id, 'version' => $purchase->fresh()->version, 'reason' => 'Fornecedor só tem 80'])->assertOk();
        $this->assertSame(['draft', 2], [$purchase->fresh()->state, $purchase->fresh()->revision]);
        $this->command($this->stock, 'purchase-save', ['id' => $purchase->id, 'version' => $purchase->fresh()->version, 'supplier_id' => $this->supplier->id,
            'location_id' => $this->warehouse->id, 'lines' => [['product_id' => $this->products['E01']->id, 'quantity' => '80', 'unit_cost' => '1.5']]])->assertOk();
        $this->command($this->stock, 'purchase-receive', ['id' => $purchase->id, 'version' => $purchase->fresh()->version, 'document_reference' => 'G2', 'lines' => []])->assertConflict();
        $this->command($this->stock, 'purchase-submit', ['id' => $purchase->id, 'version' => $purchase->fresh()->version])->assertOk();
        $this->command($this->manager, 'purchase-approve', ['id' => $purchase->id, 'version' => $purchase->fresh()->version, 'current_password' => $this->password])->assertOk();
        $line = $purchase->lines()->sole();
        $this->command($this->stock, 'purchase-receive', ['id' => $purchase->id, 'version' => $purchase->fresh()->version, 'document_reference' => 'G2',
            'lines' => [$line->id => ['quantity' => '80']]])->assertOk()->assertJsonPath('divergent', false);
        $this->assertEquals(80, $this->quantity($this->products['E01']));
        $this->signedIn($this->stock)->get(route('erp.purchases.show', $purchase->id))->assertOk()->assertSee('recebido 80 de 100 aprovado')->assertSee('recebido 80 de 80 aprovado');
        $this->command($this->manager, 'purchase-cancel', ['id' => $purchase->id, 'version' => $purchase->fresh()->version, 'reason' => 'Tarde demais', 'current_password' => $this->password])->assertConflict();
        // ERP-D: the cashier registers customers, so the ERP opens on Customers only.
        $cashier = $this->user('cashier');
        $this->signedIn($cashier)->get(route('erp.index'))->assertRedirect(route('erp.customers'));
        $this->signedIn($cashier)->get(route('erp.stock'))->assertForbidden();
        $this->signedIn($cashier)->get(route('erp.purchases'))->assertForbidden();
        $this->signedIn($this->stock)->get(route('erp.suppliers'))->assertOk()->assertSee('href="'.route('erp.suppliers', ['edit' => $this->supplier->id]).'"', false);
    }

    public function test_receipt_without_required_lot_or_expiry_is_refused_atomically(): void
    {
        $purchase = $this->approvedPurchase([['I01', '5', '300'], ['B01', '24', '25']]);
        [$meat, $drink] = $purchase->lines()->get()->all();
        $send = fn (array $lines) => $this->command($this->stock, 'purchase-receive', ['id' => $purchase->id, 'version' => $purchase->fresh()->version, 'document_reference' => 'G3', 'lines' => $lines]);

        $send([$meat->id => ['quantity' => '5', 'lot_code' => ''], $drink->id => ['quantity' => '24', 'lot_code' => 'R1']])
            ->assertUnprocessable()->assertJsonValidationErrors(["lines.{$meat->id}.lot_code", "lines.{$meat->id}.expires_at"]);
        $send([$meat->id => ['quantity' => '5', 'lot_code' => 'C1', 'expires_at' => now('Africa/Maputo')->subDay()->toDateString()], $drink->id => ['quantity' => '24', 'lot_code' => 'R1']])
            ->assertUnprocessable()->assertJsonValidationErrors("lines.{$meat->id}.expires_at");
        $this->assertSame([0, 0, 0, 'approved'], [GoodsReceipt::count(), StockLot::count(), StockMovement::count(), $purchase->fresh()->state]);
        $send([$meat->id => ['quantity' => '5.000', 'lot_code' => 'C1', 'expires_at' => now('Africa/Maputo')->addDays(4)->toDateString()], $drink->id => ['quantity' => '24', 'lot_code' => 'R1']])->assertOk();
        $this->assertSame(2, StockLot::count());
        $this->signedIn($this->stock)->get(route('erp.stock', ['alert' => 'expiring']))->assertOk()->assertSee('C1 · val.')->assertSee('Vence em 4 dia(s)')->assertDontSee('<br>Refrigerante</td>', false);
    }

    public function test_lot_costs_transfers_conserve_quantity_and_value(): void
    {
        $this->command($this->stock, 'entry', ['origin' => 'opening', 'product_id' => $this->products['E01']->id, 'location_id' => $this->warehouse->id, 'quantity' => '10', 'unit_cost' => '100'])->assertUnprocessable();
        $this->assertSame(0, StockLot::count());
        $a = $this->entry('E01', '10', '100');
        $this->travel(1)->minutes();
        $b = $this->entry('E01', '10', '120');
        $waste = fn (StockLot $lot, string $quantity) => $this->command($this->stock, 'adjust', ['balance_id' => StockBalance::where('lot_id', $lot->id)->value('id'),
            'kind' => 'waste', 'direction' => 'out', 'quantity' => $quantity] + $this->approval('Caixas danificadas'));
        $this->command($this->stock, 'adjust', ['balance_id' => StockBalance::where('lot_id', $a->id)->value('id'), 'kind' => 'waste', 'direction' => 'out', 'quantity' => '2'])->assertUnprocessable();
        $cost = $waste($a, '2')->assertOk()->json('cost_cents') + $waste($b, '1')->assertOk()->json('cost_cents');
        $this->assertSame(32000, $cost);
        $this->signedIn($this->manager)->get(route('erp.stock'))->assertOk()->assertSee('1880,00 MZN');

        $this->command($this->stock, 'transfer', ['product_id' => $this->products['E01']->id, 'from_location_id' => $this->warehouse->id, 'to_location_id' => $this->bar->id, 'quantity' => '20'])->assertConflict();
        $this->assertSame(['17.000000', 9], [$this->quantity($this->products['E01']), StockMovement::count() + 5]);
        $transfer = $this->command($this->stock, 'transfer', ['product_id' => $this->products['E01']->id, 'from_location_id' => $this->warehouse->id, 'to_location_id' => $this->bar->id, 'quantity' => '10'])
            ->assertOk()->json('lots');
        $this->assertSame([[$a->id, '8.000000'], [$b->id, '2.000000']], $transfer);
        $this->assertEquals([7, 10, 17], [$this->quantity($this->products['E01'], $this->warehouse), $this->quantity($this->products['E01'], $this->bar), $this->quantity($this->products['E01'])]);
        $this->signedIn($this->manager)->get(route('erp.stock'))->assertOk()->assertSee('1880,00 MZN');
        $this->signedIn($this->user('kitchen'))->get(route('erp.movements'))->assertOk()->assertSee('Transferência · entrada');
        $this->command($this->user('kitchen'), 'transfer', ['product_id' => $this->products['E01']->id, 'from_location_id' => $this->bar->id, 'to_location_id' => $this->warehouse->id, 'quantity' => '1'])->assertForbidden();
    }

    public function test_expired_lots_stay_blocked_and_shortage_needs_authorisation_with_provisional_cost(): void
    {
        $meat = $this->products['I01'];
        $old = $this->entry('I01', '1', '300', ['lot_code' => 'VELHO', 'expires_at' => now('Africa/Maputo')->addDay()->toDateString()]);
        $this->travel(3)->days();
        $this->assertTrue($old->fresh()->expired());
        $this->expectsNoShortageWithout($meat, '0.3');
        $this->assertSame([true, 0], [$this->issue($meat, '0.3', true)['provisional'], $this->issue($meat, '0.1', true)['cost_cents']]);
        $this->assertSame('1.000000', StockBalance::where('lot_id', $old->id)->value('quantity'));

        $fresh = $this->entry('I01', '0.2', '400', ['lot_code' => 'NOVO', 'expires_at' => now('Africa/Maputo')->addDays(10)->toDateString()]);
        $this->expectsNoShortageWithout($meat, '0.3');
        $result = $this->issue($meat, '0.3', true);
        $this->assertSame([8000, true], [$result['cost_cents'], $result['provisional']]);
        $case = ShortageCase::findOrFail($result['shortage_id']);
        $this->assertSame(['0.100000', '-0.500000', '0.000000'], [$case->quantity, StockBalance::whereNull('lot_id')->value('quantity'), StockBalance::where('lot_id', $fresh->id)->value('quantity')]);
        $this->assertNull(StockMovement::where('kind', 'shortage')->latest('id')->value('unit_cost'));

        $this->command($this->stock, 'shortage-resolve', ['id' => $case->id, 'version' => $case->version, 'resolution' => 'lot', 'reason' => 'Receção atrasada'])->assertConflict();
        $this->entry('I01', '1', '500', ['lot_code' => 'REPOSICAO', 'expires_at' => now('Africa/Maputo')->addDays(10)->toDateString()]);
        $this->command($this->stock, 'shortage-resolve', ['id' => $case->id, 'version' => $case->version, 'resolution' => 'lot', 'reason' => 'Receção atrasada'])->assertOk()->assertJsonPath('cost_cents', 5000);
        $this->assertSame(['resolved', '-0.400000'], [$case->fresh()->state, StockBalance::whereNull('lot_id')->value('quantity')]);
        $this->signedIn($this->stock)->get(route('erp.stock'))->assertOk()->assertSee('Faltas por regularizar')->assertSee('Vencido · bloqueado');
    }

    public function test_lot_expiry_follows_the_day_in_maputo_and_not_the_utc_day(): void
    {
        $this->travelTo('2026-12-15 12:00:00');
        $old = $this->entry('I01', '1', '300', ['lot_code' => 'VELHO', 'expires_at' => '2026-12-15']);
        $new = $this->entry('I01', '1', '400', ['lot_code' => 'NOVO', 'expires_at' => '2026-12-16']);
        $purchase = $this->approvedPurchase([['I01', '2', '300']]);
        $line = $purchase->lines()->value('id');
        $receive = fn (string $expires) => $this->command($this->stock, 'purchase-receive', ['id' => $purchase->id, 'version' => $purchase->fresh()->version, 'document_reference' => 'G9',
            'lines' => [$line => ['quantity' => '2', 'lot_code' => 'C9', 'expires_at' => $expires]]]);

        // 23:59 in Maputo: the lot can still be used on its last day.
        $this->travelTo('2026-12-15 21:59:00');
        $this->assertSame([false, 0, 1], [$old->fresh()->expired(), $old->fresh()->daysToExpiry(), $new->fresh()->daysToExpiry()]);

        // 01:30 of the 16th in Maputo, still the 15th in UTC: yesterday's lot is blocked, counted as expired and never issued.
        $this->travelTo('2026-12-15 23:30:00');
        $this->assertSame([true, -1, false, 0], [$old->fresh()->expired(), $old->fresh()->daysToExpiry(), $new->fresh()->expired(), $new->fresh()->daysToExpiry()]);
        $this->signedIn($this->stock)->get(route('erp.stock', ['alert' => 'expired']))->assertOk()
            ->assertSee('VELHO · val. 15/12/2026<br>', false)->assertSee('Vencido · bloqueado')->assertDontSee('NOVO · val. 16/12/2026<br>', false);
        $this->signedIn($this->stock)->get(route('erp.stock', ['alert' => 'expiring']))->assertOk()
            ->assertSee('NOVO · val. 16/12/2026<br>', false)->assertSee('Vence em 0 dia(s)')->assertDontSee('VELHO · val. 15/12/2026<br>', false);
        $this->expectsNoShortageWithout($this->products['I01'], '1.5');
        $this->assertSame([40000, false], array_values(array_intersect_key($this->issue($this->products['I01'], '1', false), ['cost_cents' => 0, 'provisional' => 0])));
        $this->assertSame(['1.000000', '0.000000'], [StockBalance::where('lot_id', $old->id)->value('quantity'), StockBalance::where('lot_id', $new->id)->value('quantity')]);

        // Entries and deliveries refuse that same lot, and accept one that expires today.
        $this->command($this->stock, 'entry', ['origin' => 'opening', 'product_id' => $this->products['I01']->id, 'location_id' => $this->warehouse->id, 'quantity' => '1', 'unit_cost' => '300',
            'lot_code' => 'TARDE', 'expires_at' => '2026-12-15'] + $this->approval())->assertUnprocessable()->assertJsonValidationErrors('expires_at');
        $receive('2026-12-15')->assertUnprocessable()->assertJsonValidationErrors("lines.$line.expires_at");
        $receive('2026-12-16')->assertOk();
    }

    private function expectsNoShortageWithout(Product $product, string $quantity): void
    {
        $before = [StockMovement::count(), ShortageCase::count()];
        try {
            $this->issue($product, $quantity, false);
            $this->fail('A falta sem autorização deveria ser recusada.');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertSame($before, [StockMovement::count(), ShortageCase::count()]);
    }

    public function test_purchase_movement_and_count_pages_show_the_time_in_maputo(): void
    {
        $this->travelTo('2026-12-10 22:30:00');
        $purchase = $this->approvedPurchase([['E01', '10', '5']]);
        $this->command($this->stock, 'purchase-receive', ['id' => $purchase->id, 'version' => $purchase->version, 'document_reference' => 'G1',
            'lines' => [$purchase->lines()->value('id') => ['quantity' => '10']]])->assertOk();
        $count = $this->command($this->stock, 'count-start', ['location_id' => $this->warehouse->id])->assertOk()->json('id');
        foreach ([route('erp.purchases.show', $purchase->id), route('erp.movements'), route('erp.counts'), route('erp.counts.show', $count)] as $page) {
            $this->signedIn($this->stock)->get($page)->assertOk()->assertSee('11/12/2026 00:30')->assertDontSee('10/12/2026 22:30');
        }
    }

    public function test_count_is_blind_frozen_and_only_adjusts_after_manager_approval(): void
    {
        $lot = $this->entry('B01', '20', '25', ['lot_code' => 'R20']);
        $count = StockCount::findOrFail($this->command($this->stock, 'count-start', ['location_id' => $this->warehouse->id])->assertOk()->json('id'));
        $this->command($this->stock, 'count-start', ['location_id' => $this->warehouse->id])->assertConflict();
        $this->command($this->stock, 'transfer', ['product_id' => $this->products['B01']->id, 'from_location_id' => $this->warehouse->id, 'to_location_id' => $this->bar->id, 'quantity' => '1'])->assertConflict();
        $line = $count->lines()->sole();
        $this->signedIn($this->stock)->get(route('erp.counts.show', $count->id))->assertOk()->assertDontSee('Esperado')->assertSee('Submeter contagem');
        $this->command($this->stock, 'count-submit', ['id' => $count->id, 'version' => $count->fresh()->version, 'counted' => [$line->id => '17']])->assertOk();
        $this->command($this->manager, 'count-resolve', ['id' => $count->id, 'version' => $count->fresh()->version, 'decision' => 'recount', 'reason' => 'Recontar a prateleira de cima', 'current_password' => $this->password])->assertOk();
        $this->assertSame(['counting', null, 1], [$count->fresh()->state, $line->fresh()->counted, $count->fresh()->recounts]);
        $this->command($this->stock, 'count-submit', ['id' => $count->id, 'version' => $count->fresh()->version, 'counted' => [$line->id => '18']])->assertOk();
        $this->assertSame('20.000000', StockBalance::where('lot_id', $lot->id)->value('quantity'));
        $this->command($this->stock, 'count-resolve', ['id' => $count->id, 'version' => $count->fresh()->version, 'decision' => 'approve', 'reason' => 'Partidas', 'current_password' => $this->password])->assertForbidden();
        $this->signedIn($this->manager)->get(route('erp.counts.show', $count->id))->assertOk()->assertSee('Esperado no corte')->assertSee('-50,00 MZN');
        $version = $count->fresh()->version;
        $this->command($this->manager, 'count-resolve', ['id' => $count->id, 'version' => $version, 'decision' => 'approve', 'reason' => 'Garrafas partidas no armazém', 'current_password' => $this->password])
            ->assertOk()->assertJsonPath('adjustments.0.quantity', '-2.000000');
        $this->command($this->manager, 'count-resolve', ['id' => $count->id, 'version' => $version, 'decision' => 'approve', 'reason' => 'Garrafas partidas no armazém', 'current_password' => $this->password])->assertConflict();
        $this->assertSame('18.000000', StockBalance::where('lot_id', $lot->id)->value('quantity'));
        $this->assertSame('Garrafas partidas no armazém', StockMovement::where('kind', 'count_adjustment')->sole()->reason);
        $this->command($this->stock, 'transfer', ['product_id' => $this->products['B01']->id, 'from_location_id' => $this->warehouse->id, 'to_location_id' => $this->bar->id, 'quantity' => '1'])->assertOk();
    }

    public function test_stock_settings_are_fixed_once_used_and_locations_keep_their_stock(): void
    {
        $this->entry('E01', '3', null);
        $product = $this->products['E01'];
        $catalog = fn (array $data) => $this->signedIn($this->stock)->postJson(route('pos.catalog.save', 'product'), $data + ['command_key' => (string) Str::uuid(), 'id' => $product->id,
            'version' => $product->fresh()->version, 'code' => 'E01', 'name' => 'Embalagem', 'category_id' => $product->category_id, 'base_unit' => 'un',
            'active' => '1', 'pos_enabled' => '0', 'reason' => 'Revisão do cadastro', 'current_password' => $this->password]);
        $catalog(['stock_tracked' => '1', 'lot_tracked' => '1', 'expiry_required' => '0'])->assertConflict();
        $catalog(['stock_tracked' => '1', 'lot_tracked' => '0', 'expiry_required' => '0', 'name' => 'Embalagem take-away'])->assertOk();
        $this->signedIn($this->stock)->postJson(route('pos.catalog.save', 'product'), ['command_key' => (string) Str::uuid(), 'code' => 'X01', 'name' => 'Inválido',
            'category_id' => $product->category_id, 'base_unit' => 'kg', 'active' => '1', 'pos_enabled' => '0', 'stock_tracked' => '0', 'lot_tracked' => '1',
            'reason' => 'Novo produto', 'current_password' => $this->password])->assertUnprocessable();
        $this->signedIn($this->stock)->get(route('erp.stock'))->assertOk()->assertSee('Provisório');

        $admin = $this->user('admin');
        $this->signedIn($admin)->put(route('adm.installation.update', ['kind' => 'locations', 'id' => $this->warehouse->id]), [
            'version' => $this->warehouse->fresh()->version, 'code' => 'ARM', 'name' => 'Armazém', 'kind' => 'warehouse', 'active' => '0', 'reason' => 'Fecho do armazém', 'current_password' => $this->password,
        ])->assertSessionHasErrors('active');
        $this->assertTrue($this->warehouse->fresh()->active);
    }
}
