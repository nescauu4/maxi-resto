<?php

namespace Tests\Feature;

use App\Actions\Pos\CashRegister;
use App\Models\CashSession;
use App\Models\Category;
use App\Models\Device;
use App\Models\PaymentAttempt;
use App\Models\PaymentRefund;
use App\Models\PosOrder;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ReceivingAccount;
use App\Models\Sale;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class PosCorrectionsTest extends FoundationTestCase
{
    private User $cashier;

    private User $manager;

    private CashSession $session;

    private Product $product;

    private ReceivingAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cashier = $this->user();
        $this->manager = $this->user('manager');
        $device = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'POS01', 'name' => 'POS de ensaio', 'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $this->signedIn($this->cashier)->withSession(['pos_terminal' => ['id' => $device->id, 'fingerprint' => $device->credential_hash]]);
        $id = $this->command('open', ['opening' => '1000'] + $this->approval())->assertOk()->json('id');
        $this->session = CashSession::findOrFail($id);
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'CAT', 'name' => 'Ensaio']);
        $this->product = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => 'P01', 'name' => 'Produto de ensaio', 'base_unit' => 'un', 'active' => true, 'pos_enabled' => true, 'version' => 1]);
        ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $this->product->id, 'version' => 1, 'unit_price' => '100', 'valid_from' => now()->subMinute()]);
        $this->account = ReceivingAccount::create(['establishment_id' => $this->establishment->id, 'code' => 'MP', 'method' => 'mpesa', 'name' => 'Conta de ensaio']);
    }

    private function command(string $operation, array $data = []): TestResponse
    {
        return $this->postJson(route('pos.command', $operation), $data + ['command_key' => (string) Str::uuid()]);
    }

    private function approval(?User $manager = null): array
    {
        return ['manager_username' => ($manager ?? $this->manager)->username, 'manager_password' => $this->password, 'reason' => 'Operação autorizada em ensaio'];
    }

    private function order(string $quantity = '3'): PosOrder
    {
        $id = $this->command('order')->assertOk()->json('id');
        $this->command('line', ['order_id' => $id, 'version' => 1, 'product_id' => $this->product->id, 'quantity' => $quantity])->assertOk();

        return PosOrder::findOrFail($id);
    }

    private function sale(): Sale
    {
        $order = $this->order();
        $id = $this->command('confirm', ['order_id' => $order->id, 'version' => $order->version])->assertOk()->json('id');

        return Sale::findOrFail($id);
    }

    private function pay(Sale $sale, string $amount = '300', string $method = 'cash'): PaymentAttempt
    {
        $id = $this->command('payment', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'method' => $method, 'amount' => $amount,
            'tendered' => $amount, 'account_id' => $this->account->id, 'external_reference' => 'IN'.Str::random(12)])->assertOk()->json('payment_id');
        if ($method !== 'cash') {
            $this->command('verify', ['payment_id' => $id, 'verified' => 1, 'evidence' => 'Recebimento externo sintético'])->assertOk();
        }

        return PaymentAttempt::findOrFail($id);
    }

    private function adjust(Sale $sale, string $quantity = '1', array $extra = []): TestResponse
    {
        return $this->command('adjust', $extra + ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'kind' => 'return',
            'line_id' => $sale->lines->first()->id, 'quantity' => $quantity, 'physical_state' => 'not_used'] + $this->approval());
    }

    private function refund(PaymentAttempt $payment, string $amount, array $extra = []): TestResponse
    {
        return $this->command('refund', $extra + ['payment_id' => $payment->id, 'version' => $payment->sale->fresh()->version, 'amount' => $amount, 'cash_handed' => 1] + $this->approval());
    }

    private function verifyRefund(int $id, array $extra = []): TestResponse
    {
        return $this->command('confirm-refund', $extra + ['refund_id' => $id, 'sent' => 1, 'external_reference' => 'OUT'.Str::random(12), 'evidence' => 'Saída sintética verificada']);
    }

    public function test_discount_distribution_preserves_cents_and_sale_snapshot(): void
    {
        $order = $this->order('1');
        foreach ([2, 3] as $version) {
            $this->command('line', ['order_id' => $order->id, 'version' => $version, 'product_id' => $this->product->id, 'quantity' => '1'])->assertOk();
        }
        $this->command('discount', ['order_id' => $order->id, 'version' => 4, 'discount_kind' => 'amount', 'discount_value' => '100'] + $this->approval())->assertOk()->assertJsonPath('total_cents', 20000);
        $saleId = $this->command('confirm', ['order_id' => $order->id, 'version' => 5])->assertOk()->json('id');
        $sale = Sale::findOrFail($saleId);
        $this->assertSame([3334, 3333, 3333], $sale->lines()->orderBy('id')->pluck('discount_cents')->all());
        $this->assertSame([6666, 6667, 6667], $sale->lines()->orderBy('id')->pluck('total_cents')->all());
        $this->assertSame(20000, $sale->total_cents);
        $this->assertSame(10000, $sale->discount_cents);
        $this->get('/pos/vendas/'.$sale->id)->assertOk()->assertSee('Desconto incluído');
        $this->assertSame([1 => 1, 2 => 0, 3 => 0], Money::allocate(1, [1 => 1, 2 => 1, 3 => 1]));
    }

    public function test_discount_change_requires_reapproval_after_line_edit(): void
    {
        $order = $this->order();
        $this->command('discount', ['order_id' => $order->id, 'version' => 2, 'discount_kind' => 'percent', 'discount_value' => '10.01'] + $this->approval())->assertOk()->assertJsonPath('discount_cents', 3003);
        $this->command('line', ['order_id' => $order->id, 'version' => 3, 'line_id' => $order->lines->first()->id, 'product_id' => $this->product->id, 'quantity' => '2'])->assertOk()->assertJsonPath('discount_invalidated', true);
        $this->assertSame(0, $order->fresh()->discount_cents);
        $this->assertNull($order->fresh()->discount_command_id);
        $this->command('discount', ['order_id' => $order->id, 'version' => 2, 'discount_kind' => 'amount', 'discount_value' => '1'] + $this->approval())->assertConflict();
        $this->command('discount', ['order_id' => $order->id, 'version' => 4, 'discount_kind' => 'percent', 'discount_value' => '100.01'] + $this->approval())->assertUnprocessable();
        $this->command('confirm', ['order_id' => $order->id, 'version' => 4])->assertOk()->assertJsonPath('total_cents', 20000);
    }

    public function test_admin_can_approve_discount_but_not_return(): void
    {
        $admin = $this->user('admin');
        $order = $this->order();
        $this->command('discount', ['order_id' => $order->id, 'version' => 2, 'discount_kind' => 'amount', 'discount_value' => '30'] + $this->approval($admin))->assertOk();
        $saleId = $this->command('confirm', ['order_id' => $order->id, 'version' => 3])->assertOk()->json('id');
        $sale = Sale::findOrFail($saleId);
        $this->adjust($sale, '1', $this->approval($admin))->assertUnprocessable();
        $this->assertDatabaseCount('sale_adjustments', 0);
        $this->assertSame(27000, $sale->fresh()->total_cents);
    }

    public function test_revoked_discount_authority_blocks_checkout(): void
    {
        $order = $this->order();
        $this->command('discount', ['order_id' => $order->id, 'version' => 2, 'discount_kind' => 'amount', 'discount_value' => '10'] + $this->approval())->assertOk();
        $this->deny($this->manager, 'prices.change');
        $this->command('confirm', ['order_id' => $order->id, 'version' => 3])->assertForbidden();
        $this->assertDatabaseCount('sales', 0);
    }

    private function deny(User $user, string $permission): void
    {
        DB::table('permission_user')->insert(['establishment_id' => $user->establishment_id, 'user_id' => $user->id,
            'permission_id' => DB::table('permissions')->where('code', $permission)->value('id'), 'effect' => 'deny']);
    }

    public function test_partial_return_and_cash_refund_preserve_original_and_apply_once(): void
    {
        $sale = $this->sale();
        $payment = $this->pay($sale);
        $adjustKey = (string) Str::uuid();
        $version = $sale->fresh()->version;
        $this->adjust($sale, '1', ['command_key' => $adjustKey, 'version' => $version])->assertOk()->assertJsonPath('credit_cents', 10000);
        $this->adjust($sale, '1', ['command_key' => $adjustKey, 'version' => $version])->assertOk();
        $refundData = ['command_key' => (string) Str::uuid(), 'version' => $sale->fresh()->version];
        $result = $this->refund($payment, '100', $refundData)->assertOk()->assertJsonPath('refund_state', 'confirmed')->json();
        $this->refund($payment, '100', $refundData)->assertOk()->assertJsonPath('refund_id', $result['refund_id']);
        $sale->refresh();
        $this->assertSame(30000, $sale->total_cents);
        $this->assertSame(30000, $sale->paid_cents);
        $this->assertSame(10000, $sale->adjusted_cents);
        $this->assertSame(10000, $sale->refunded_cents);
        $this->assertSame(0, $sale->credit());
        $this->assertSame(120000, app(CashRegister::class)->expected($this->session));
        $this->assertDatabaseCount('sale_adjustments', 1);
        $this->assertDatabaseCount('payment_refunds', 1);
        $this->assertSame('3.000000', $sale->lines->first()->quantity);
        $this->get('/pos/vendas/'.$sale->id)->assertOk()->assertSee('Reembolsado da venda')->assertSee('Devolução parcial');
    }

    public function test_correction_of_partially_paid_sale_shows_credit_separately(): void
    {
        $sale = $this->sale();
        $payment = $this->pay($sale, '200');
        $this->adjust($sale, '2')->assertOk()->assertJsonPath('balance_cents', 0)->assertJsonPath('credit_cents', 10000);
        $this->refund($payment, '101')->assertConflict();
        $this->refund($payment, '50')->assertOk()->assertJsonPath('credit_cents', 5000);
        $this->assertSame(10000, $sale->fresh()->netTotal());
        $this->assertSame(15000, $sale->fresh()->netPaid());
        $this->get('/pos/vendas/'.$sale->id)->assertOk()->assertSee('Crédito a devolver');
    }

    public function test_quantity_limits_physical_usage_and_cumulative_rounding(): void
    {
        $order = $this->order();
        $this->command('discount', ['order_id' => $order->id, 'version' => 2, 'discount_kind' => 'amount', 'discount_value' => '0.01'] + $this->approval())->assertOk();
        $sale = Sale::findOrFail($this->command('confirm', ['order_id' => $order->id, 'version' => 3])->assertOk()->json('id'));
        $this->adjust($sale, '4')->assertUnprocessable();
        $this->adjust($sale, '0.5')->assertUnprocessable();
        $this->adjust($sale, '1', ['physical_state' => 'used'])->assertUnprocessable();
        $this->adjust($sale, '1', ['physical_state' => 'used', 'destination' => 'Consumo em ensaio; sem perda física'])->assertOk()->assertJsonPath('amount_cents', 10000);
        $this->adjust($sale)->assertOk()->assertJsonPath('amount_cents', 9999);
        $this->adjust($sale)->assertOk()->assertJsonPath('amount_cents', 10000);
        $this->adjust($sale)->assertUnprocessable();
        $this->assertSame(29999, $sale->fresh()->adjusted_cents);
        $this->assertDatabaseHas('sale_adjustment_lines', ['physical_state' => 'used', 'destination' => 'Consumo em ensaio; sem perda física']);
        $this->assertDatabaseCount('cash_movements', 1);
    }

    public function test_full_cancel_unpaid_sale_preserves_lines_without_creating_refund(): void
    {
        $sale = $this->sale();
        $this->adjust($sale, '1', ['kind' => 'cancel'])->assertOk()->assertJsonPath('amount_cents', 30000)->assertJsonPath('credit_cents', 0);
        $this->adjust($sale, '1', ['kind' => 'cancel'])->assertConflict();
        $this->assertSame(0, $sale->fresh()->balance());
        $this->assertDatabaseCount('sale_lines', 1);
        $this->assertDatabaseCount('payment_refunds', 0);
        $this->assertDatabaseCount('cash_movements', 1);
    }

    public function test_sale_page_shows_compact_quantities_and_hides_correction_form_when_nothing_remains(): void
    {
        $sale = $this->sale();
        $this->get(route('pos.sales.show', $sale))->assertOk()->assertSee('3 un')->assertDontSee('3.000000')->assertSee('Autorizar correção da venda');
        $this->adjust($sale, '1')->assertOk();
        $this->get(route('pos.sales.show', $sale))->assertOk()->assertSee('já corrigido 1')->assertSee('Autorizar correção da venda');
        $this->adjust($sale->fresh(), '1', ['kind' => 'cancel'])->assertOk();
        $this->get(route('pos.sales.show', $sale))->assertOk()->assertSee('Todas as quantidades desta venda já foram corrigidas.')->assertDontSee('Autorizar correção da venda');
    }

    public function test_refund_requires_real_received_credit_permission_and_handed_cash(): void
    {
        $sale = $this->sale();
        $payment = $this->pay($sale);
        $this->refund($payment, '100')->assertConflict();
        $this->adjust($sale)->assertOk();
        $this->refund($payment, '100', ['cash_handed' => 0])->assertUnprocessable();
        $this->assertDatabaseCount('payment_refunds', 0);
        $this->deny($this->cashier, 'refunds.execute');
        $this->refund($payment, '100')->assertForbidden();
        $this->assertDatabaseCount('payment_refunds', 0);
        $this->assertSame(130000, app(CashRegister::class)->expected($this->session));
    }

    public function test_digital_refund_reserves_credit_until_confirmed_and_reference_is_unique(): void
    {
        $sale = $this->sale();
        $payment = $this->pay($sale, '300', 'mpesa');
        $this->adjust($sale, '3')->assertOk();
        $refund = $this->refund($payment, '200', ['method' => 'cash'])->assertOk()->assertJsonPath('refund_state', 'pending')->json('refund_id');
        $this->assertSame(30000, $sale->fresh()->credit());
        $this->refund($payment, '101')->assertUnprocessable();
        $verify = ['command_key' => (string) Str::uuid(), 'external_reference' => 'OUT-001'];
        $this->verifyRefund($refund, $verify)->assertOk()->assertJsonPath('credit_cents', 10000);
        $this->verifyRefund($refund, $verify)->assertOk();
        $second = $this->refund($payment, '100')->assertOk()->json('refund_id');
        $this->verifyRefund($second, ['external_reference' => 'out-001'])->assertConflict();
        $this->verifyRefund($second)->assertOk()->assertJsonPath('credit_cents', 0);
        $this->assertSame(30000, $payment->fresh()->refunded_cents);
        $this->assertDatabaseCount('cash_movements', 1);
    }

    public function test_divergent_receipt_is_resolved_by_refund_without_changing_sale_allocation(): void
    {
        $sale = $this->sale();
        $this->pay($sale);
        $excess = $this->pay($sale, '400', 'mpesa');
        $this->assertSame('divergent', $excess->state);
        $refund = $this->refund($excess, '400')->assertOk()->json('refund_id');
        $this->verifyRefund($refund)->assertOk();
        $sale->refresh();
        $this->assertSame(30000, $sale->paid_cents);
        $this->assertSame(0, $sale->refunded_cents);
        $this->assertSame(0, $sale->credit());
        $this->assertSame(0, PaymentAttempt::unresolved()->count());
        $this->get('/pos/vendas/'.$sale->id)->assertOk()->assertSee('Resolvido por reembolso integral.');
    }

    public function test_rejection_of_pending_receipt_preserves_reference_and_never_refunds(): void
    {
        $sale = $this->sale();
        $payment = $this->command('payment', ['sale_id' => $sale->id, 'version' => 1, 'method' => 'mpesa', 'amount' => '300', 'account_id' => $this->account->id, 'external_reference' => 'NOT-RECEIVED'])->assertOk()->json('payment_id');
        $this->command('reject-payment', ['payment_id' => $payment, 'version' => 2, 'not_received' => 1] + $this->approval())->assertOk();
        $this->assertDatabaseHas('payment_attempts', ['id' => $payment, 'state' => 'rejected', 'reference_key' => 'NOT-RECEIVED']);
        $this->assertSame(30000, $sale->fresh()->balance());
        $this->refund(PaymentAttempt::find($payment), '300')->assertConflict();
        $this->assertDatabaseCount('payment_refunds', 0);
    }

    public function test_voided_request_releases_reservation_and_confirmed_refund_cannot_be_voided(): void
    {
        $sale = $this->sale();
        $payment = $this->pay($sale, '300', 'mpesa');
        $this->adjust($sale)->assertOk();
        $refund = $this->refund($payment, '100')->assertOk()->json('refund_id');
        $this->command('void-refund', ['refund_id' => $refund, 'not_sent' => 1] + $this->approval())->assertOk();
        $this->assertSame(0, $payment->fresh()->refunded_cents);
        $this->verifyRefund($refund)->assertConflict();
        $next = $this->refund($payment, '100')->assertOk()->json('refund_id');
        $this->verifyRefund($next)->assertOk();
        $this->command('void-refund', ['refund_id' => $next, 'not_sent' => 1] + $this->approval())->assertConflict();
    }

    public function test_revoked_approver_requires_reauthorization_without_losing_original_command(): void
    {
        $sale = $this->sale();
        $payment = $this->pay($sale, '300', 'mpesa');
        $this->adjust($sale)->assertOk();
        $refundId = $this->refund($payment, '100')->assertOk()->json('refund_id');
        $refund = PaymentRefund::findOrFail($refundId);
        $originalCommand = $refund->command_id;
        $this->deny($this->manager, 'sales.reverse.approve');
        $this->verifyRefund($refundId)->assertForbidden();
        $manager = $this->user('manager');
        $this->command('reauthorize-refund', ['refund_id' => $refundId] + $this->approval($manager))->assertOk();
        $this->assertSame($originalCommand, $refund->fresh()->command_id);
        $this->assertNotSame($originalCommand, $refund->fresh()->approval_command_id);
        $this->verifyRefund($refundId)->assertOk();
    }

    public function test_refund_after_close_leaves_frozen_snapshot_unchanged(): void
    {
        $sale = $this->sale();
        $payment = $this->pay($sale, '300', 'mpesa');
        $this->adjust($sale)->assertOk();
        $refundId = $this->refund($payment, '100')->assertOk()->json('refund_id');
        $data = fn () => ['session_id' => $this->session->id, 'version' => $this->session->fresh()->version];
        $this->command('count', $data())->assertOk();
        $this->command('submit-count', $data() + ['counted' => '1000'])->assertOk();
        $this->command('close', $data() + $this->approval())->assertUnprocessable();
        $this->command('close', $data() + ['accept_pending' => 1] + $this->approval())->assertOk();
        $snapshot = $this->session->fresh()->closing_snapshot;
        $this->assertCount(1, $snapshot['pending_refunds']);
        $this->verifyRefund($refundId)->assertConflict();
        $newSession = $this->command('open', ['opening' => '1000'] + $this->approval())->assertOk()->json('id');
        $this->verifyRefund($refundId)->assertOk()->assertJsonPath('verification_session_id', $newSession);
        $this->assertSame($snapshot, $this->session->fresh()->closing_snapshot);
        $this->assertSame(0, $sale->fresh()->credit());
        $this->get('/pos/fechos/'.$this->session->id)->assertOk()->assertSee('pendente no fecho');
    }

    public function test_audit_failure_rolls_back_refund_counters_and_cash_exit(): void
    {
        $sale = $this->sale();
        $payment = $this->pay($sale);
        $this->adjust($sale)->assertOk();
        DB::listen(function (QueryExecuted $query): void {
            if (str_contains($query->sql, 'insert into `audit_events`') && in_array('pos.refund.requested', $query->bindings, true)) {
                throw new \RuntimeException('Falha de auditoria simulada no reembolso');
            }
        });
        $this->refund($payment, '100')->assertStatus(500);
        $this->assertDatabaseCount('payment_refunds', 0);
        $this->assertDatabaseMissing('cash_movements', ['kind' => 'refund']);
        $this->assertSame(0, $payment->fresh()->refunded_cents);
        $this->assertSame(10000, $sale->fresh()->credit());
    }
}
