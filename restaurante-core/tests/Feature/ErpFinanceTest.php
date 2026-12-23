<?php

namespace Tests\Feature;

use App\Actions\Erp\FinanceReport;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Category;
use App\Models\CustomerReceipt;
use App\Models\Device;
use App\Models\FinanceObligation;
use App\Models\ObligationPayment;
use App\Models\PaymentAttempt;
use App\Models\PosOrder;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\PurchaseOrder;
use App\Models\ReceivingAccount;
use App\Models\ReconciliationLine;
use App\Models\Sale;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class ErpFinanceTest extends FoundationTestCase
{
    private User $manager;

    private User $finance;

    private User $cashier;

    private Device $pos;

    private CashSession $session;

    private Product $product;

    private ReceivingAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = $this->user('manager');
        $this->finance = $this->user('finance');
        $this->cashier = $this->user();
        $this->pos = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'POS01', 'name' => 'POS de ensaio', 'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $this->session = CashSession::findOrFail($this->pos('open', ['opening' => '1000'] + $this->approval())->assertOk()->json('id'));
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'CAT', 'name' => 'Ensaio']);
        $this->product = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => 'P01', 'name' => 'Prato', 'base_unit' => 'un', 'active' => true, 'pos_enabled' => true, 'version' => 1]);
        ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $this->product->id, 'version' => 1, 'unit_price' => '100', 'valid_from' => now()->subMinute()]);
        $this->account = ReceivingAccount::create(['establishment_id' => $this->establishment->id, 'code' => 'MP', 'method' => 'mpesa', 'name' => 'M-Pesa']);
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

    private function expense(string $amount = '500'): FinanceObligation
    {
        return FinanceObligation::findOrFail($this->erp($this->finance, 'expense-save', ['category' => 'maintenance', 'description' => 'Reparação do fogão',
            'beneficiary' => 'Oficina Ensaio', 'amount' => $amount, 'due_at' => now('Africa/Maputo')->addDays(5)->toDateString()])->assertOk()->json('id'));
    }

    private function sale(string $quantity): Sale
    {
        $order = $this->pos('order')->assertOk()->json('id');
        $this->pos('line', ['order_id' => $order, 'version' => 1, 'product_id' => $this->product->id, 'quantity' => $quantity])->assertOk();

        return Sale::findOrFail($this->pos('confirm', ['order_id' => $order, 'version' => PosOrder::findOrFail($order)->version])->assertOk()->json('id'));
    }

    public function test_an_approved_expense_is_paid_in_parts_and_only_cash_moves_the_cash_session(): void
    {
        $expense = $this->expense();
        $this->assertSame(['requested', 0], [$expense->state, $expense->paid_cents]);
        $this->erp($this->finance, 'expense-approve', ['id' => $expense->id, 'version' => $expense->version, 'current_password' => $this->password])->assertForbidden();
        $this->pos('obligation-pay-cash', ['id' => $expense->id, 'version' => $expense->version, 'amount' => '200'])->assertConflict();
        $this->erp($this->manager, 'expense-approve', ['id' => $expense->id, 'version' => $expense->version])->assertUnprocessable();
        $this->erp($this->manager, 'expense-approve', ['id' => $expense->id, 'version' => $expense->version, 'current_password' => $this->password])->assertOk();

        // TS-48: 200,00 in cash at the cash desk and 300,00 by transfer; one expense, two payments, balance 0,00.
        $cash = ['id' => $expense->id, 'version' => $expense->fresh()->version, 'amount' => '200', 'command_key' => (string) Str::uuid()];
        $first = $this->pos('obligation-pay-cash', $cash)->assertOk()->assertJsonPath('balance_cents', 30000)->json();
        $this->assertEquals($first, $this->pos('obligation-pay-cash', $cash)->assertOk()->json());
        $this->pos('obligation-pay-cash', ['id' => $expense->id, 'version' => $expense->fresh()->version, 'amount' => '1200'])->assertConflict();
        $transfer = ['id' => $expense->id, 'version' => $expense->fresh()->version, 'method' => 'transfer', 'amount' => '300', 'paid_at' => now('Africa/Maputo')->toDateString(),
            'paid_from' => 'Banco · conta corrente', 'external_reference' => 'TRF 001'];
        $this->erp($this->cashier, 'obligation-pay', $transfer)->assertForbidden();
        $this->erp($this->finance, 'obligation-pay', $transfer)->assertOk()->assertJsonPath('balance_cents', 0)->assertJsonPath('state', 'paid');
        $this->assertSame(1, FinanceObligation::count());
        $this->assertSame(2, ObligationPayment::where('obligation_id', $expense->id)->count());
        $this->assertSame([-20000], CashMovement::where('kind', 'expense_payment')->pluck('amount_cents')->all());
        $this->assertSame(80000, (int) CashMovement::where('cash_session_id', $this->session->id)->sum('amount_cents'));

        // Voiding keeps the history and reopens the balance; a cash payment can only be voided at the cash desk.
        $transferPayment = ObligationPayment::where('method', 'transfer')->firstOrFail();
        $cashPayment = ObligationPayment::where('method', 'cash')->firstOrFail();
        $this->erp($this->finance, 'obligation-payment-void', ['payment_id' => $transferPayment->id])->assertUnprocessable()->assertJsonValidationErrors('manager_username');
        $this->erp($this->finance, 'obligation-payment-void', ['payment_id' => $cashPayment->id] + $this->approval())->assertConflict();
        $this->erp($this->finance, 'obligation-payment-void', ['payment_id' => $transferPayment->id] + $this->approval('Transferência devolvida pelo banco'))
            ->assertOk()->assertJsonPath('balance_cents', 30000);
        $this->assertSame(['voided', 'approved'], [$transferPayment->fresh()->state, $expense->fresh()->state]);
        $this->pos('obligation-payment-void-cash', ['payment_id' => $cashPayment->id] + $this->approval('Pagamento em duplicado'))->assertOk()->assertJsonPath('balance_cents', 50000);
        $this->assertSame(100000, (int) CashMovement::where('cash_session_id', $this->session->id)->sum('amount_cents'));
        $this->erp($this->manager, 'obligation-cancel', ['id' => $expense->id, 'version' => $expense->fresh()->version, 'note' => 'Oficina não fez o trabalho', 'current_password' => $this->password])
            ->assertOk()->assertJsonPath('state', 'cancelled');
        $this->signedIn($this->finance)->get(route('erp.payables.show', $expense->id))->assertOk()->assertSee('Oficina Ensaio')->assertSee('TRF 001')->assertSee('Anulado');
    }

    public function test_a_voided_reference_can_be_registered_again_and_dates_follow_maputo(): void
    {
        // 23:30 UTC on the 15th is 01:30 on the 16th in Maputo: «today» for the restaurant is the 16th.
        $this->travelTo(CarbonImmutable::parse('2026-12-15 23:30:00', 'UTC'));
        $expense = $this->expense();
        $expense->update(['due_at' => '2026-12-15']);
        $this->erp($this->manager, 'expense-approve', ['id' => $expense->id, 'version' => $expense->fresh()->version, 'current_password' => $this->password])->assertOk();
        $this->assertTrue($expense->fresh()->overdue());
        $pay = fn (string $amount) => $this->erp($this->finance, 'obligation-pay', ['id' => $expense->id, 'version' => $expense->fresh()->version, 'method' => 'transfer',
            'amount' => $amount, 'paid_at' => '2026-12-16', 'paid_from' => 'Banco', 'external_reference' => 'TRF 9']);
        $payment = $pay('50')->assertOk()->json('payment_id');
        $this->erp($this->finance, 'obligation-payment-void', ['payment_id' => $payment] + $this->approval('Valor errado'))->assertOk();
        // The same bank operation, now with the right amount: the voided record keeps its history and does not block it.
        $pay('500')->assertOk()->assertJsonPath('state', 'paid');
        $pay('1')->assertConflict();
        $this->assertSame('2026-12-16', ObligationPayment::where('state', 'confirmed')->firstOrFail()->paid_at->toDateString());
    }

    public function test_a_received_purchase_gives_one_supplier_obligation_per_purchase_and_document(): void
    {
        $supplier = Supplier::create(['establishment_id' => $this->establishment->id, 'code' => 'F01', 'name' => 'Fornecedor Ensaio']);
        $location = StockLocation::create(['establishment_id' => $this->establishment->id, 'code' => 'ARM', 'name' => 'Armazém', 'kind' => 'warehouse']);
        $purchase = fn (string $state) => PurchaseOrder::create(['establishment_id' => $this->establishment->id, 'supplier_id' => $supplier->id, 'location_id' => $location->id,
            'state' => $state, 'total_cents' => 123456, 'created_by' => $this->finance->id, 'approved_by' => $this->manager->id, 'approved_at' => now()]);
        $approved = $purchase('approved');
        $received = $purchase('received');
        $this->erp($this->finance, 'invoice-register', ['purchase_id' => $approved->id, 'document_reference' => 'FT 1'])->assertConflict();
        $this->erp($this->finance, 'invoice-register', ['purchase_id' => $received->id, 'document_reference' => 'FT 1', 'due_at' => now('Africa/Maputo')->subDay()->toDateString()])
            ->assertOk()->assertJsonPath('amount_cents', 123456);
        $this->erp($this->finance, 'invoice-register', ['purchase_id' => $received->id, 'document_reference' => 'FT 2'])->assertConflict();
        $this->erp($this->finance, 'invoice-register', ['purchase_id' => $purchase('received')->id, 'document_reference' => 'ft1'])->assertUnprocessable()->assertJsonValidationErrors('document_reference');
        $obligation = FinanceObligation::firstOrFail();
        $this->assertSame(['approved', 'supplier', $this->manager->id], [$obligation->state, $obligation->kind, $obligation->decided_by]);
        $this->assertTrue($obligation->overdue());
        $this->signedIn($this->manager)->get(route('erp.payables'))->assertOk()->assertSee('CP-'.$obligation->id)->assertSee('Vencida');
        $this->signedIn($this->cashier)->withSession(['pos_terminal' => ['id' => $this->pos->id, 'fingerprint' => $this->pos->credential_hash]])
            ->get(route('pos.payouts'))->assertOk()->assertSee('Fornecedor Ensaio');
        $this->signedIn($this->cashier)->get(route('erp.payables'))->assertForbidden();
    }

    public function test_unallocated_customer_credit_is_refunded_once_with_the_manager(): void
    {
        $customer = $this->erp($this->finance, 'customer', ['code' => 'C1', 'kind' => 'company', 'name' => 'Escola Central'])->assertOk()->json('id');
        $quotation = $this->erp($this->finance, 'quotation-save', ['customer_id' => $customer, 'payment_terms' => 'prepaid', 'valid_until' => now('Africa/Maputo')->toDateString(),
            'lines' => [['product_id' => $this->product->id, 'quantity' => '10']]])->assertOk()->json('id');
        $this->erp($this->finance, 'quotation-issue', ['quotation_id' => $quotation, 'version' => 1])->assertOk();
        $order = $this->erp($this->finance, 'quotation-accept', ['quotation_id' => $quotation, 'version' => 2])->assertOk()->json('id');
        $receipt = $this->pos('b2b-deposit', ['order_id' => $order, 'version' => 1, 'method' => 'cash', 'amount' => '400'])->assertOk()->json('receipt_id');
        $refund = ['receipt_id' => $receipt, 'method' => 'cash', 'amount' => '150'] + $this->approval('Cliente desistiu de parte');
        $this->pos('customer-credit-refund', $refund)->assertConflict();
        $this->erp($this->finance, 'b2b-cancel', ['order_id' => $order, 'version' => 2] + $this->approval('Cliente desistiu'))->assertOk();

        $this->pos('customer-credit-refund', ['amount' => '500'] + $refund)->assertConflict();
        $this->pos('customer-credit-refund', ['reason' => ''] + $refund)->assertUnprocessable();
        $this->pos('customer-credit-refund', $refund)->assertOk()->assertJsonPath('available_cents', 25000);
        $this->assertSame([-15000], CashMovement::where('kind', 'customer_refund')->pluck('amount_cents')->all());
        $this->assertSame([40000, 0, 15000], [CustomerReceipt::findOrFail($receipt)->amount_cents, CustomerReceipt::findOrFail($receipt)->allocated_cents, CustomerReceipt::findOrFail($receipt)->refunded_cents]);
        $this->assertSame(25000, (new FinanceReport)->summary($this->establishment->id, CarbonImmutable::today('Africa/Maputo'), CarbonImmutable::today('Africa/Maputo'))['customer_credit_cents']);
        $this->signedIn($this->cashier)->withSession(['pos_terminal' => ['id' => $this->pos->id, 'fingerprint' => $this->pos->credential_hash]])
            ->get(route('pos.payouts'))->assertOk()->assertSee('Escola Central')->assertSee('250,00 MZN');
    }

    public function test_reconciliation_links_evidence_by_reference_and_never_by_amount(): void
    {
        $sale = $this->sale('3');
        $payment = PaymentAttempt::findOrFail($this->pos('payment', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'method' => 'mpesa', 'amount' => '300',
            'account_id' => $this->account->id, 'external_reference' => 'MP 555'])->assertOk()->json('payment_id'));
        $line = fn (string $reference, string $amount) => $this->erp($this->finance, 'reconciliation-record', ['account_id' => $this->account->id,
            'observed_on' => now('Africa/Maputo')->toDateString(), 'external_reference' => $reference, 'amount' => $amount]);

        $line('mp555', '300')->assertOk()->assertJsonPath('status', 'matched')->assertJsonPath('match_id', $payment->id)->assertJsonPath('match_state', 'pending');
        $this->assertSame('pending', $payment->fresh()->state);
        $line('MP 555', '300')->assertConflict();
        $line('MP 999', '300')->assertOk()->assertJsonPath('status', 'unmatched');
        $other = $this->sale('2');
        $this->pos('payment', ['sale_id' => $other->id, 'version' => $other->fresh()->version, 'method' => 'mpesa', 'amount' => '200', 'account_id' => $this->account->id, 'external_reference' => 'MP 777'])->assertOk();
        $divergent = $line('MP777', '150')->assertOk()->assertJsonPath('status', 'divergent')->assertJsonPath('expected_cents', 20000)->json('id');
        $this->assertSame(3, ReconciliationLine::count());
        $this->assertSame(2, PaymentAttempt::count());

        $this->erp($this->finance, 'reconciliation-resolve', ['line_id' => $divergent, 'manager_username' => $this->finance->username, 'manager_password' => $this->password, 'reason' => 'Ver extrato'])
            ->assertUnprocessable();
        $this->erp($this->finance, 'reconciliation-resolve', ['line_id' => $divergent] + $this->approval('Cliente enviou o resto em numerário'))->assertOk();
        $this->erp($this->finance, 'reconciliation-resolve', ['line_id' => ReconciliationLine::where('status', 'matched')->value('id')] + $this->approval())->assertConflict();
        $this->signedIn($this->finance)->get(route('erp.reconciliation'))->assertOk()->assertSee('MP 999')->assertSee('Recebido sem registo');
        $this->signedIn($this->cashier)->get(route('erp.reconciliation'))->assertForbidden();
    }

    public function test_summary_keeps_net_sales_receipts_balance_and_pending_apart(): void
    {
        // TS-49: sale 1.000,00, adjustment −100,00, received 600,00 and pending 300,00.
        $sale = $this->sale('10');
        $this->pos('adjust', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'kind' => 'return', 'line_id' => $sale->lines()->value('id'),
            'quantity' => '1', 'physical_state' => 'not_used'] + $this->approval())->assertOk();
        $this->pos('payment', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'method' => 'cash', 'amount' => '600', 'tendered' => '600'])->assertOk();
        $this->pos('payment', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'method' => 'mpesa', 'amount' => '300', 'account_id' => $this->account->id, 'external_reference' => 'MP 1'])->assertOk();
        $summary = (new FinanceReport)->summary($this->establishment->id, CarbonImmutable::today('Africa/Maputo'), CarbonImmutable::today('Africa/Maputo'));
        $this->assertSame([100000, 10000, 90000, 60000, 30000, 30000],
            [$summary['sales_cents'], $summary['adjustments_cents'], $summary['net_sales_cents'], $summary['net_received_cents'], $summary['balance_due_cents'], $summary['pending_cents']]);
        $yesterday = (new FinanceReport)->summary($this->establishment->id, CarbonImmutable::yesterday(), CarbonImmutable::yesterday());
        $this->assertSame(0, $yesterday['net_sales_cents']);
        $this->signedIn($this->finance)->get(route('erp.finance'))->assertOk()->assertSee('900,00 MZN')->assertSee('600,00 MZN');
        $this->signedIn($this->finance)->get(route('erp.finance', ['de' => '2026-12-10', 'ate' => '2026-12-01']))->assertRedirect();
        $this->signedIn($this->finance)->get(route('erp.index'))->assertRedirect(route('erp.finance'));
    }
}
