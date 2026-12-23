<?php

namespace Tests\Feature;

use App\Actions\Erp\Credit;
use App\Models\B2bDelivery;
use App\Models\B2bOrder;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\Device;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductPrice;
use App\Models\Quotation;
use App\Models\ReceivingAccount;
use App\Models\RecipeVersion;
use App\Models\Sale;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class ErpB2bTest extends FoundationTestCase
{
    private User $manager;

    private User $finance;

    private User $cashier;

    private Device $pos;

    private StockLocation $kitchen;

    private Product $sauce;

    private Product $meat;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = $this->user('manager');
        $this->finance = $this->user('finance');
        $this->cashier = $this->user();
        $this->pos = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'POS01', 'name' => 'POS de ensaio', 'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $this->kitchen = StockLocation::create(['establishment_id' => $this->establishment->id, 'code' => 'COZ', 'name' => 'Cozinha', 'kind' => 'kitchen']);
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'CAT', 'name' => 'Ensaio']);
        [$this->sauce, $this->meat] = collect([['P03', 'Molho da casa', '10', 'un'], ['I01', 'Carne', '500', 'kg']])->map(function ($row) use ($category) {
            $product = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => $row[0], 'name' => $row[1], 'base_unit' => $row[3],
                'active' => true, 'pos_enabled' => true, 'version' => 1, 'stock_tracked' => true, 'stock_location_id' => $this->kitchen->id]);
            ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $product->id, 'version' => 1, 'unit_price' => $row[2], 'valid_from' => now()->subMinute()]);

            return $product;
        })->all();
        $this->customer = Customer::findOrFail($this->erp($this->finance, 'customer', ['code' => 'c01', 'kind' => 'company', 'name' => 'Escola Central', 'tax_id' => '400000001'])->assertOk()->json('id'));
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

    private function approval(string $reason = 'Autorizado em ensaio'): array
    {
        return ['manager_username' => $this->manager->username, 'manager_password' => $this->password, 'reason' => $reason];
    }

    private function quotation(string $quantity, string $terms = 'prepaid', ?string $price = null, ?Customer $customer = null): Quotation
    {
        return Quotation::findOrFail($this->erp($this->finance, 'quotation-save', ['customer_id' => ($customer ?? $this->customer)->id, 'payment_terms' => $terms,
            'valid_until' => now('Africa/Maputo')->addDays(7)->toDateString(), 'lines' => [['product_id' => $this->sauce->id, 'quantity' => $quantity, 'unit_price' => $price ?? ''], ['product_id' => '']]])
            ->assertOk()->json('id'));
    }

    private function issue(Quotation $quotation, array $extra = []): TestResponse
    {
        return $this->erp($this->finance, 'quotation-issue', ['quotation_id' => $quotation->id, 'version' => $quotation->fresh()->version] + $extra);
    }

    private function accepted(string $quantity, string $terms = 'prepaid'): B2bOrder
    {
        $quotation = $this->quotation($quantity, $terms);
        $this->issue($quotation)->assertOk();

        return B2bOrder::findOrFail($this->erp($this->finance, 'quotation-accept', ['quotation_id' => $quotation->id, 'version' => $quotation->fresh()->version])->assertOk()->json('id'));
    }

    private function openCash(): void
    {
        $this->pos('open', ['opening' => '1000'] + $this->approval())->assertOk();
    }

    private function deliver(B2bOrder $order, string $quantity, array $extra = []): TestResponse
    {
        return $this->pos('b2b-deliver', ['order_id' => $order->id, 'version' => $order->fresh()->version,
            'quantities' => [$order->lines()->value('id') => $quantity], 'received_by' => 'Sr. Tembe'] + $extra);
    }

    public function test_accepting_a_quotation_creates_one_order_and_changes_need_a_new_version(): void
    {
        $this->erp($this->cashier, 'quotation-save', ['customer_id' => $this->customer->id, 'payment_terms' => 'prepaid', 'lines' => []])->assertForbidden();
        $quotation = $this->quotation('100');
        $this->assertSame([100000, 'draft', 1], [$quotation->total_cents, $quotation->state, $quotation->revision]);
        $this->erp($this->finance, 'quotation-issue', ['quotation_id' => $quotation->id, 'version' => $quotation->version])->assertOk();

        // TS-45: the same acceptance retried returns the same order; another acceptance is refused.
        $data = ['quotation_id' => $quotation->id, 'version' => $quotation->fresh()->version, 'note' => 'Diretora', 'command_key' => (string) Str::uuid()];
        $first = $this->erp($this->finance, 'quotation-accept', $data)->assertOk()->json();
        $this->assertEquals($first, $this->erp($this->finance, 'quotation-accept', $data)->assertOk()->json());
        $this->erp($this->finance, 'quotation-accept', ['quotation_id' => $quotation->id, 'version' => $quotation->fresh()->version])->assertConflict();
        $this->erp($this->finance, 'quotation-revise', ['quotation_id' => $quotation->id, 'version' => $quotation->fresh()->version])->assertConflict();
        $this->assertSame(1, B2bOrder::count());
        $this->assertSame(['100.000000', '10.000000'], [B2bOrder::sole()->lines()->value('quantity'), B2bOrder::sole()->lines()->value('unit_price')]);

        // An expired version is never accepted silently; a renewal is a new revision.
        $old = $this->quotation('20');
        $this->issue($old)->assertOk();
        $this->travel(8)->days();
        $this->erp($this->finance, 'quotation-accept', ['quotation_id' => $old->id, 'version' => $old->fresh()->version])->assertConflict()->assertSee('expirou');
        $renewal = Quotation::findOrFail($this->erp($this->finance, 'quotation-revise', ['quotation_id' => $old->id, 'version' => $old->fresh()->version])->assertOk()->json('id'));
        $this->assertSame(['superseded', 2, $old->series], [$old->fresh()->state, $renewal->revision, $renewal->series]);
        $this->issue($renewal)->assertUnprocessable()->assertJsonValidationErrors('valid_until');

        // A price below the catalogue needs someone with prices.change.
        $special = $this->quotation('50', 'prepaid', '8,50');
        $this->issue($special)->assertUnprocessable()->assertJsonValidationErrors('manager_username');
        $this->issue($special, $this->approval('Preço de volume acordado'))->assertOk()->assertJsonPath('special_prices', 1);
        $this->assertDatabaseHas('pos_approvals', ['operation' => 'quotation_price', 'approver_id' => $this->manager->id]);
        $this->erp($this->finance, 'quotation-save', ['customer_id' => $this->customer->id, 'payment_terms' => 'credit', 'valid_until' => now('Africa/Maputo')->addDay()->toDateString(),
            'lines' => [['product_id' => $this->sauce->id, 'quantity' => '1']]])->assertOk();
        $this->issue(Quotation::latest('id')->first())->assertConflict()->assertJsonPath('message', fn (string $m) => str_contains($m, 'não está autorizado'));
    }

    public function test_only_the_latest_version_can_be_revised_so_a_series_is_accepted_once(): void
    {
        $v1 = $this->quotation('10');
        $this->issue($v1)->assertOk();
        $this->erp($this->finance, 'quotation-reject', ['quotation_id' => $v1->id, 'version' => $v1->fresh()->version, 'note' => 'Caro'])->assertOk();
        $v2 = Quotation::findOrFail($this->erp($this->finance, 'quotation-revise', ['quotation_id' => $v1->id, 'version' => $v1->fresh()->version])->assertOk()->json('id'));
        $this->erp($this->finance, 'quotation-save', ['quotation_id' => $v2->id, 'version' => $v2->version, 'payment_terms' => 'prepaid',
            'valid_until' => now('Africa/Maputo')->addDays(7)->toDateString(), 'lines' => [['product_id' => $this->sauce->id, 'quantity' => '12']]])->assertOk();
        $this->issue($v2)->assertOk();

        // Reviving the rejected v1 would leave two live versions of one quotation, each acceptable once.
        $this->erp($this->finance, 'quotation-revise', ['quotation_id' => $v1->id, 'version' => $v1->fresh()->version])->assertConflict();
        $this->assertSame(2, Quotation::where('series', $v1->series)->count());
        $this->erp($this->finance, 'quotation-accept', ['quotation_id' => $v2->id, 'version' => $v2->fresh()->version])->assertOk();
        $this->assertSame(1, B2bOrder::whereIn('quotation_id', Quotation::where('series', $v1->series)->pluck('id'))->count());
    }

    public function test_deposit_is_allocated_once_to_a_partial_delivery_and_goods_leave_after_payment(): void
    {
        $order = $this->accepted('100');
        $this->erp($this->user('stock'), 'entry', ['origin' => 'opening', 'product_id' => $this->sauce->id, 'location_id' => $this->kitchen->id, 'quantity' => '100', 'unit_cost' => '4'] + $this->approval('Abertura'))->assertOk();
        $this->erp($this->manager, 'stock-activate', ['current_password' => $this->password])->assertOk();
        $this->openCash();

        $this->pos('b2b-deposit', ['order_id' => $order->id, 'version' => $order->fresh()->version, 'method' => 'cash', 'amount' => '1000.01'])->assertConflict();
        $this->pos('b2b-deposit', ['order_id' => $order->id, 'version' => $order->fresh()->version, 'method' => 'cash', 'amount' => '300'])->assertOk()->assertJsonPath('deposit_available_cents', 30000);

        // TS-46: deliver 40 → sale 400,00; the 300,00 deposit is allocated, 100,00 remain; 60 still to deliver.
        $this->deliver($order, '60.5')->assertUnprocessable();
        $result = $this->deliver($order, '40')->assertOk()->json();
        $this->assertSame([40000, 30000, 10000, 'awaiting_payment'], [$result['total_cents'], $result['allocated_cents'], $result['balance_cents'], $result['state']]);
        $order = $order->fresh(['lines', 'receipts']);
        $this->assertSame([0, '60', 'partially_delivered'], [$order->availableDeposit(), (string) $order->lines[0]->remaining()->strippedOfTrailingZeros(), $order->state]);
        $this->assertSame(0, Sale::findOrFail($result['id'])->payments()->count());
        $this->assertEquals(100, StockBalance::where('product_id', $this->sauce->id)->sum('quantity'));

        // Paid is required before the goods leave (PR-05); the balance is a normal payment of the sale.
        $this->pos('b2b-dispatch', ['delivery_id' => $result['delivery_id'], 'received_by' => 'Sr. Tembe'])->assertConflict();
        $sale = Sale::findOrFail($result['id']);
        $this->pos('payment', ['sale_id' => $sale->id, 'version' => $sale->version, 'method' => 'cash', 'amount' => '100', 'tendered' => '100'])->assertOk();
        $this->pos('b2b-dispatch', ['delivery_id' => $result['delivery_id']])->assertUnprocessable()->assertJsonValidationErrors('received_by');
        $this->pos('b2b-dispatch', ['delivery_id' => $result['delivery_id'], 'received_by' => 'Sr. Tembe'])->assertOk()->assertJsonPath('stock_cost_cents', 16000);
        $this->assertEquals(60, StockBalance::where('product_id', $this->sauce->id)->sum('quantity'));
        $this->assertSame(['dispatched', 'Sr. Tembe'], [B2bDelivery::sole()->state, B2bDelivery::sole()->received_by]);

        // Money received once: 300,00 deposit + 100,00 balance; the allocation added no cash.
        $this->assertSame([30000, 10000], [(int) CashMovement::where('kind', 'customer_receipt')->sum('amount_cents'), (int) CashMovement::where('kind', 'payment')->sum('amount_cents')]);
        $this->assertSame([40000, 0], [$sale->fresh()->paid_cents, $sale->fresh()->balance()]);
        $this->pos('adjust', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'kind' => 'cancel'] + $this->approval())->assertConflict();

        // Digital deposits count only when verified.
        $account = ReceivingAccount::create(['establishment_id' => $this->establishment->id, 'code' => 'MP', 'method' => 'mpesa', 'name' => 'M-Pesa']);
        $receipt = $this->pos('b2b-deposit', ['order_id' => $order->id, 'version' => $order->fresh()->version, 'method' => 'mpesa', 'amount' => '200', 'account_id' => $account->id, 'external_reference' => 'mp 77'])
            ->assertOk()->assertJsonPath('deposit_available_cents', 0)->json('receipt_id');
        $this->pos('b2b-deposit', ['order_id' => $order->id, 'version' => $order->fresh()->version, 'method' => 'mpesa', 'amount' => '10', 'account_id' => $account->id, 'external_reference' => 'MP77'])->assertConflict();
        $this->pos('b2b-deposit-verify', ['receipt_id' => $receipt, 'verified' => 1, 'evidence' => 'SMS de confirmação'])->assertOk();
        $this->assertSame(20000, $order->fresh(['receipts'])->availableDeposit());

        // Cancelling the remainder keeps the deposit as customer credit, used by the next order of the same customer.
        $this->erp($this->finance, 'b2b-cancel', ['order_id' => $order->id, 'version' => $order->fresh()->version] + $this->approval('Cliente reduziu a encomenda'))
            ->assertOk()->assertJsonPath('state', 'completed')->assertJsonPath('deposit_left_cents', 20000);
        $next = $this->accepted('10');
        $this->deliver($next, '10')->assertOk()->assertJsonPath('allocated_cents', 10000)->assertJsonPath('state', 'dispatched');
        $this->assertSame(10000, CustomerReceipt::findOrFail($receipt)->available());
    }

    public function test_a_pending_digital_deposit_must_be_accepted_when_closing_the_cash_session(): void
    {
        $this->openCash();
        $order = $this->accepted('100');
        $account = ReceivingAccount::create(['establishment_id' => $this->establishment->id, 'code' => 'MP', 'method' => 'mpesa', 'name' => 'M-Pesa']);
        $this->pos('b2b-deposit', ['order_id' => $order->id, 'version' => $order->fresh()->version, 'method' => 'mpesa', 'amount' => '200', 'account_id' => $account->id, 'external_reference' => 'MP90'])->assertOk();
        $session = CashSession::where('device_id', $this->pos->id)->latest('id')->firstOrFail();
        $data = fn () => ['session_id' => $session->id, 'version' => $session->fresh()->version];
        $this->pos('count', $data())->assertOk();
        $this->pos('submit-count', $data() + ['counted' => '1000'])->assertOk();
        $this->signedIn($this->cashier)->withSession(['pos_terminal' => ['id' => $this->pos->id, 'fingerprint' => $this->pos->credential_hash]])
            ->get(route('pos.cash'))->assertOk()->assertSee('Sinal B2B');
        $this->pos('close', $data() + $this->approval())->assertUnprocessable()->assertJsonValidationErrors('accept_pending');
        $this->pos('close', $data() + ['accept_pending' => 1] + $this->approval())->assertOk();
        $this->assertSame([20000], array_column($session->fresh()->closing_snapshot['pending_deposits'], 'amount_cents'));
    }

    public function test_credit_needs_the_manager_and_the_limit_is_checked_again_on_every_commitment(): void
    {
        $this->erp($this->finance, 'customer-credit', ['id' => $this->customer->id, 'version' => $this->customer->version, 'enabled' => 1, 'credit_limit' => '1000', 'credit_days' => 30, 'current_password' => $this->password])->assertForbidden();
        $this->erp($this->manager, 'customer-credit', ['id' => $this->customer->id, 'version' => $this->customer->fresh()->version, 'enabled' => 1, 'credit_limit' => '1000', 'credit_days' => 30])->assertUnprocessable();
        $this->erp($this->manager, 'customer-credit', ['id' => $this->customer->id, 'version' => $this->customer->fresh()->version, 'enabled' => 1, 'credit_limit' => '1000', 'credit_days' => 30, 'current_password' => $this->password])
            ->assertOk()->assertJsonPath('exposure_cents', 0);
        $first = $this->accepted('80', 'credit');

        // TS-47: limit 1 000,00 with 800,00 exposed: one more 150,00 fits (950,00), the next is refused.
        [$a, $b] = [$this->quotation('15', 'credit'), $this->quotation('15', 'credit')];
        $this->issue($a)->assertOk();
        $this->issue($b)->assertOk();
        $this->erp($this->finance, 'quotation-accept', ['quotation_id' => $a->id, 'version' => $a->fresh()->version])->assertOk();
        $this->erp($this->finance, 'quotation-accept', ['quotation_id' => $b->id, 'version' => $b->fresh()->version])->assertConflict()->assertSee('1100,00 MZN');
        $this->assertSame(['issued', 2], [$b->fresh()->state, B2bOrder::count()]);
        $this->assertSame(95000, app(Credit::class)->exposure($this->customer->fresh()));

        // Delivering on credit turns the commitment into a balance with a due date; exposure is not added twice.
        $this->openCash();
        $result = $this->deliver($first, '30')->assertOk()->json();
        $this->assertSame(['dispatched', 30000, now('Africa/Maputo')->addDays(30)->toDateString()], [$result['state'], $result['balance_cents'], $result['credit_due_at']]);
        $this->assertSame(95000, app(Credit::class)->exposure($this->customer->fresh()));

        // A lower limit applies at the next commitment.
        $this->erp($this->manager, 'customer-credit', ['id' => $this->customer->id, 'version' => $this->customer->fresh()->version, 'enabled' => 1, 'credit_limit' => '900', 'credit_days' => 15, 'current_password' => $this->password])->assertOk();
        $this->deliver($first, '10')->assertConflict()->assertSee('acima do limite');
        $this->assertSame('30.000000', $first->lines()->value('delivered_quantity'));
        $this->signedIn($this->finance)->get(route('erp.customers.show', $this->customer->id))->assertOk()->assertSee('950,00 MZN')->assertSee('900,00 MZN');
        $orderLink = route('erp.orders.show', $first->id);
        $this->signedIn($this->manager)->get(route('erp.customers.show', $this->customer->id))->assertOk()->assertSee($orderLink);
        $this->signedIn($this->cashier)->get(route('erp.customers.show', $this->customer->id))->assertOk()->assertSee($first->reference())->assertDontSee($orderLink);
    }

    public function test_production_is_generated_explicitly_and_only_for_what_is_missing(): void
    {
        $recipe = RecipeVersion::create(['establishment_id' => $this->establishment->id, 'product_id' => $this->sauce->id, 'number' => 1, 'yield_quantity' => '10',
            'state' => 'active', 'version' => 1, 'created_by' => $this->manager->id, 'activated_by' => $this->manager->id, 'activated_at' => now()]);
        $recipe->components()->create(['establishment_id' => $this->establishment->id, 'product_id' => $this->meat->id, 'quantity' => '1', 'basis' => 'gross', 'loss_rate' => '0']);
        $order = $this->accepted('100');
        $this->assertSame(0, ProductionOrder::count());
        $line = $order->lines()->value('id');
        $this->erp($this->finance, 'b2b-produce', ['order_id' => $order->id, 'version' => $order->fresh()->version, 'line_id' => $line, 'location_id' => $this->kitchen->id])->assertForbidden();
        $this->erp($this->manager, 'b2b-produce', ['order_id' => $order->id, 'version' => $order->fresh()->version, 'line_id' => $line, 'location_id' => $this->kitchen->id])
            ->assertOk()->assertJsonPath('planned_quantity', '100.000000');
        $this->erp($this->manager, 'b2b-produce', ['order_id' => $order->id, 'version' => $order->fresh()->version, 'line_id' => $line, 'location_id' => $this->kitchen->id])->assertConflict();
        $this->assertSame(['in_progress', $line], [$order->fresh()->state, ProductionOrder::sole()->b2b_order_line_id]);

        $this->signedIn($this->finance)->get(route('erp.b2b'))->assertOk()->assertSee('Escola Central');
        $this->signedIn($this->finance)->get(route('erp.orders.show', $order->id))->assertOk()->assertSee('ENC-'.$order->id)->assertSee('OP-');
        $this->signedIn($this->finance)->get(route('erp.quotations.show', $order->quotation_id))->assertOk()->assertSee('Aceite');
        $this->signedIn($this->cashier)->withSession(['pos_terminal' => ['id' => $this->pos->id, 'fingerprint' => $this->pos->credential_hash]])->get(route('pos.b2b.show', $order->id))->assertOk()->assertSee('Escola Central');
        $this->signedIn($this->cashier)->get(route('erp.b2b'))->assertForbidden();
        $this->signedIn($this->cashier)->get(route('erp.customers'))->assertOk();
    }

    public function test_deliveries_are_invoiced_to_the_customer_with_the_deposit_and_the_credit_due_date(): void
    {
        $this->customer->update(['address' => 'Av. da Escola 5']);
        $this->flushSession();
        $this->signedIn($this->user('admin'))->put(route('adm.invoicing.update'), ['version' => 0, 'legal_name' => 'Sabores de Ensaio, Lda', 'nuit' => '400123456', 'address' => 'Maputo',
            'charges_vat' => '1', 'standard_rate' => '16', 'enabled' => '1', 'reason' => 'Dados de ensaio', 'current_password' => $this->password])->assertSessionHasNoErrors()->assertRedirect();
        $order = $this->accepted('100');
        $this->openCash();
        $this->pos('b2b-deposit', ['order_id' => $order->id, 'version' => $order->fresh()->version, 'method' => 'cash', 'amount' => '300'])->assertOk();
        $this->assertSame(0, Invoice::count(), 'Um sinal ainda não é uma venda.');
        $sale = Sale::findOrFail($this->deliver($order, '40')->assertOk()->assertJsonMissingPath('invoice')->json('id'));
        $this->pos('payment', ['sale_id' => $sale->id, 'version' => $sale->version, 'method' => 'cash', 'amount' => '100', 'tendered' => '100'])->assertOk()->assertJsonStructure(['invoice']);
        $invoice = Invoice::sole();
        $this->assertSame(['Escola Central', '400000001', 'Av. da Escola 5', 40000, 40000, null],
            [$invoice->customer_name, $invoice->customer_nuit, $invoice->customer_address, $invoice->total_cents, $invoice->paid_cents, $invoice->due_on]);
        $this->assertSame([['deposit', 30000], ['cash', 10000]], array_map(fn (array $payment) => [$payment['method'], $payment['cents']], $invoice->payments));

        // Handed over on credit: the invoice leaves with the goods and says when it is due; paying later issues nothing else.
        $this->erp($this->manager, 'customer-credit', ['id' => $this->customer->id, 'version' => $this->customer->fresh()->version, 'enabled' => 1, 'credit_limit' => '1000', 'credit_days' => 30, 'current_password' => $this->password])->assertOk();
        $sale = Sale::findOrFail($this->deliver($this->accepted('20', 'credit'), '20')->assertOk()->assertJsonStructure(['invoice'])->json('id'));
        $credit = Invoice::latest('id')->first();
        $this->assertSame([20000, 0, 20000, now('Africa/Maputo')->addDays(30)->toDateString()], [$credit->total_cents, $credit->paid_cents, $credit->unpaid(), $credit->due_on->toDateString()]);
        $this->pos('payment', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'method' => 'cash', 'amount' => '200', 'tendered' => '200'])->assertOk()->assertJsonMissingPath('invoice');
        $this->assertSame(2, Invoice::count());
    }
}
