<?php

namespace Tests\Feature;

use App\Actions\Pos\CashRegister;
use App\Models\CashSession;
use App\Models\Category;
use App\Models\Device;
use App\Models\Establishment;
use App\Models\PaymentAttempt;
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

class PosCounterTest extends FoundationTestCase
{
    private User $cashier;

    private User $manager;

    private Device $terminal;

    private Product $product;

    private ReceivingAccount $account;

    private string $deviceSecret;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cashier = $this->user();
        $this->manager = $this->user('manager');
        $this->deviceSecret = bin2hex(random_bytes(32));
        $this->terminal = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'POS01', 'name' => 'Balcão',
            'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', $this->deviceSecret)]);
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'COMIDA', 'name' => 'Refeições']);
        $this->product = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id,
            'code' => 'PRATO', 'name' => 'Prato de ensaio', 'base_unit' => 'un', 'active' => true, 'pos_enabled' => true, 'version' => 1]);
        ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $this->product->id,
            'version' => 1, 'unit_price' => '650.000000', 'currency' => 'MZN', 'valid_from' => now()->subMinute()]);
        $this->account = ReceivingAccount::create(['establishment_id' => $this->establishment->id, 'code' => 'MP01', 'method' => 'mpesa', 'name' => 'Conta de ensaio']);
        $this->asCashier();
    }

    private function asCashier(): void
    {
        $this->signedIn($this->cashier)->withSession(['pos_terminal' => ['id' => $this->terminal->id, 'fingerprint' => $this->terminal->credential_hash]]);
    }

    private function approval(): array
    {
        return ['manager_username' => $this->manager->username, 'manager_password' => $this->password, 'reason' => 'Conferido em ensaio'];
    }

    private function command(string $operation, array $data = []): TestResponse
    {
        return $this->postJson(route('pos.command', $operation), $data + ['command_key' => (string) Str::uuid()]);
    }

    private function open(): CashSession
    {
        $result = $this->command('open', ['opening' => '1000.00'] + $this->approval())->assertOk()->json();

        return CashSession::findOrFail($result['id']);
    }

    private function sale(): Sale
    {
        $order = $this->command('order')->assertOk()->json('id');
        $this->command('line', ['order_id' => $order, 'version' => 1, 'product_id' => $this->product->id, 'quantity' => '1'])->assertOk();
        $sale = $this->command('confirm', ['order_id' => $order, 'version' => 2])->assertOk()->json('id');

        return Sale::findOrFail($sale);
    }

    private function payment(Sale $sale, string $method, string $amount, array $extra = []): TestResponse
    {
        return $this->command('payment', $extra + ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'method' => $method, 'amount' => $amount,
            'account_id' => $this->account->id, 'external_reference' => 'REF-'.Str::random(10)]);
    }

    private function sessionData(CashSession $session): array
    {
        return ['session_id' => $session->id, 'version' => $session->fresh()->version];
    }

    public function test_terminal_requires_real_credential_and_revocation_takes_effect(): void
    {
        $this->flushSession();
        $tablesLink = 'href="'.route('pos.tables').'"';
        $this->signedIn($this->cashier)->get('/pos')->assertOk()->assertSee('Vincular este POS')->assertDontSee($tablesLink, false);
        $this->get('/')->assertOk()->assertDontSee($tablesLink, false);
        $this->post('/pos/terminal', ['terminal_secret' => $this->deviceSecret])->assertRedirect('/pos');
        $this->get('/pos')->assertOk()->assertSee('Balcão')->assertSee($tablesLink, false);
        $this->terminal->update(['credential_hash' => hash('sha256', Str::random(64))]);
        $this->get('/pos')->assertOk()->assertSee('Vincular este POS')->assertDontSee($tablesLink, false);
        $this->getJson('/pos')->assertForbidden();
        $this->command('open', ['opening' => '1'] + $this->approval())->assertForbidden();
        $this->assertDatabaseCount('cash_sessions', 0);
    }

    public function test_admin_cannot_approve_cash_and_rejected_approval_leaves_no_effect_or_secret(): void
    {
        $admin = $this->user('admin');
        $this->command('open', ['opening' => '1000', 'manager_username' => $admin->username, 'manager_password' => $this->password, 'reason' => 'Teste de limite'])->assertUnprocessable();
        $this->assertDatabaseCount('cash_sessions', 0);
        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertDatabaseCount('pos_approvals', 0);
        $this->assertDatabaseCount('pos_commands', 0);
        $audit = DB::table('audit_events')->pluck('context')->implode('');
        $this->assertStringNotContainsString($this->password, $audit);
        $this->assertStringNotContainsString($this->deviceSecret, $audit);
        $this->assertDatabaseHas('audit_events', ['action' => 'pos.operation.denied']);
    }

    public function test_open_is_idempotent_unique_and_approval_consumed_once(): void
    {
        $data = ['opening' => '1000.00', 'command_key' => (string) Str::uuid()] + $this->approval();
        $first = $this->command('open', $data)->assertOk()->json();
        $this->command('open', $data)->assertOk()->assertExactJson($first);
        $this->command('open', array_replace($data, ['opening' => '2000.00']))->assertConflict();
        $this->command('open', ['opening' => '1000.00'] + $this->approval())->assertConflict();
        $this->assertDatabaseCount('cash_sessions', 1);
        $this->assertDatabaseCount('cash_movements', 1);
        $this->assertDatabaseCount('pos_approvals', 1);
        $this->assertDatabaseHas('pos_approvals', ['approver_id' => $this->manager->id, 'self_approved' => false]);
    }

    public function test_manager_with_cashier_role_can_self_approve_but_explicit_deny_wins(): void
    {
        $this->grantRole($this->cashier, 'manager');
        $data = ['opening' => '0', 'manager_username' => $this->cashier->username, 'manager_password' => $this->password, 'reason' => 'Abertura própria'];
        $this->command('open', $data)->assertOk();
        $this->assertDatabaseHas('pos_approvals', ['requester_id' => $this->cashier->id, 'approver_id' => $this->cashier->id, 'self_approved' => true]);
        DB::table('permission_user')->insert(['establishment_id' => $this->establishment->id, 'user_id' => $this->cashier->id,
            'permission_id' => DB::table('permissions')->where('code', 'payments.record')->value('id'), 'effect' => 'deny']);
        $sale = $this->sale();
        $this->payment($sale, 'cash', '650.00', ['tendered' => '650'])->assertForbidden();
        $this->assertDatabaseCount('payment_attempts', 0);
    }

    public function test_catalogue_prices_are_computed_on_server_and_confirmed_sale_is_immutable(): void
    {
        $this->open();
        $order = $this->command('order')->assertOk()->json('id');
        $this->command('line', ['order_id' => $order, 'version' => 1, 'product_id' => $this->product->id,
            'quantity' => '2', 'unit_price' => '0.01', 'total_cents' => 1])->assertOk()->assertJsonPath('total_cents', 130000);
        $this->command('line', ['order_id' => $order, 'version' => 1, 'product_id' => $this->product->id, 'quantity' => '1'])->assertConflict();
        $key = (string) Str::uuid();
        $data = ['order_id' => $order, 'version' => 2, 'command_key' => $key];
        $saleId = $this->command('confirm', $data)->assertOk()->json('id');
        $this->command('confirm', $data)->assertOk()->assertJsonPath('id', $saleId);
        $this->command('confirm', ['order_id' => $order, 'version' => 2])->assertOk()->assertJsonPath('id', $saleId);
        $this->command('remove-line', ['order_id' => $order, 'version' => 3, 'line_id' => 1])->assertConflict();
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('sale_lines', 1);
        $this->assertDatabaseHas('sales', ['id' => $saleId, 'total_cents' => 130000, 'paid_cents' => 0]);
    }

    public function test_price_change_requires_review_and_does_not_reprice_confirmed_sales(): void
    {
        $this->open();
        $original = $this->sale();
        $order = $this->command('order')->assertOk()->json('id');
        $this->command('line', ['order_id' => $order, 'version' => 1, 'product_id' => $this->product->id, 'quantity' => '1'])->assertOk();
        $this->signedIn($this->manager);
        $this->postJson('/pos/catalogo/price', ['id' => $this->product->id, 'version' => 1, 'unit_price' => '700',
            'command_key' => (string) Str::uuid(), 'reason' => 'Novo preço de ensaio', 'current_password' => $this->password])->assertOk();
        $this->asCashier();
        $this->command('confirm', ['order_id' => $order, 'version' => 2])->assertConflict();
        $this->command('refresh', ['order_id' => $order, 'version' => 2])->assertOk();
        $this->command('confirm', ['order_id' => $order, 'version' => 3])->assertOk()->assertJsonPath('total_cents', 70000);
        $this->assertSame(65000, $original->fresh()->total_cents);
        $this->assertSame('650.000000', $original->lines->first()->unit_price);
    }

    public function test_invalid_quantities_money_and_unavailable_products_are_rejected_without_effects(): void
    {
        $this->open();
        $order = $this->command('order')->assertOk()->json('id');
        foreach (['0', '-1', '0.5', '1e2', '1.0000001', '1000000'] as $quantity) {
            $this->command('line', ['order_id' => $order, 'version' => 1, 'product_id' => $this->product->id, 'quantity' => $quantity])->assertUnprocessable();
        }
        $this->product->update(['active' => false]);
        $this->command('line', ['order_id' => $order, 'version' => 1, 'product_id' => $this->product->id, 'quantity' => '1'])->assertConflict();
        $this->assertDatabaseCount('pos_order_lines', 0);
        $this->assertSame(1, PosOrder::find($order)->version);
        $this->assertSame(1, Money::line('0.5', '0.01'));
        $this->assertSame(10001, Money::line('0.33335', '300'));
        $this->assertSame('650,01 MZN', Money::display(65001));
    }

    public function test_mixed_payment_preserves_pending_balance_and_correct_cash_change(): void
    {
        $session = $this->open();
        $sale = $this->sale();
        $digital = $this->payment($sale, 'mpesa', '500')->assertOk()->assertJsonPath('balance_cents', 65000)->json('payment_id');
        $this->assertSame(0, $sale->fresh()->paid_cents);
        $verify = ['payment_id' => $digital, 'verified' => 1, 'evidence' => 'Extrato do comerciante conferido', 'command_key' => (string) Str::uuid()];
        $this->command('verify', $verify)->assertOk()->assertJsonPath('balance_cents', 15000);
        $this->command('verify', $verify)->assertOk()->assertJsonPath('balance_cents', 15000);
        $this->payment($sale, 'cash', '150', ['tendered' => '200'])->assertOk()->assertJsonPath('change_cents', 5000)->assertJsonPath('balance_cents', 0);
        $this->assertSame(115000, app(CashRegister::class)->expected($session));
        $this->assertSame(65000, $sale->fresh()->paid_cents);
        $this->assertDatabaseCount('payment_attempts', 2);
        $this->assertDatabaseCount('cash_movements', 2);
        $this->get('/pos/vendas/'.$sale->id)->assertOk()->assertSee('50,00 MZN')->assertSee('Liquidada');
    }

    public function test_payment_payload_replay_and_overpayment_do_not_duplicate_cash(): void
    {
        $this->open();
        $sale = $this->sale();
        $data = ['sale_id' => $sale->id, 'version' => 1, 'method' => 'cash', 'amount' => '200', 'tendered' => '200', 'command_key' => (string) Str::uuid()];
        $this->command('payment', $data)->assertOk()->assertJsonPath('balance_cents', 45000);
        $this->command('payment', $data)->assertOk()->assertJsonPath('balance_cents', 45000);
        $this->command('payment', array_replace($data, ['amount' => '300']))->assertConflict();
        $this->payment($sale, 'cash', '500', ['tendered' => '500'])->assertConflict();
        $this->payment($sale, 'cash', '100', ['tendered' => '99'])->assertUnprocessable();
        foreach (['0', '-1', '1.001', '1e2', 1.5] as $invalid) {
            $this->command('payment', ['sale_id' => $sale->id, 'version' => 2, 'method' => 'cash', 'amount' => $invalid, 'tendered' => '100'])->assertUnprocessable();
        }
        $this->assertDatabaseCount('payment_attempts', 1);
        $this->assertDatabaseCount('cash_movements', 2);
        $this->assertSame(20000, $sale->fresh()->paid_cents);
    }

    public function test_reference_uniqueness_and_excess_digital_is_retained_as_divergence(): void
    {
        $this->open();
        $sale = $this->sale();
        $first = $this->payment($sale, 'mpesa', '650', ['external_reference' => ' Abc 123 '])->assertOk()->json('payment_id');
        $this->payment($sale, 'mpesa', '650', ['external_reference' => 'ABC123'])->assertConflict();
        $second = $this->payment($sale, 'mpesa', '650', ['external_reference' => 'OTHER123'])->assertOk()->json('payment_id');
        foreach ([$first, $second] as $id) {
            $this->command('verify', ['payment_id' => $id, 'verified' => 1, 'evidence' => 'Verificado no extrato independente'])->assertOk();
        }
        $this->assertDatabaseHas('payment_attempts', ['id' => $first, 'state' => 'confirmed']);
        $this->assertDatabaseHas('payment_attempts', ['id' => $second, 'state' => 'divergent', 'amount_cents' => 65000]);
        $this->assertSame(65000, $sale->fresh()->paid_cents);
        $this->get('/pos/pendentes')->assertOk()->assertSee('OTHER123')->assertSee('Divergência');
    }

    public function test_close_is_blind_frozen_and_late_digital_confirmation_preserves_origin(): void
    {
        $session = $this->open();
        $sale = $this->sale();
        $this->payment($sale, 'cash', '250', ['tendered' => '250'])->assertOk();
        $pending = $this->payment($sale, 'mpesa', '400')->assertOk()->json('payment_id');
        $this->command('move', $this->sessionData($session) + ['kind' => 'supply', 'amount' => '200'] + $this->approval())->assertOk();
        $this->command('move', $this->sessionData($session) + ['kind' => 'withdrawal', 'amount' => '300'] + $this->approval())->assertOk();
        $this->command('count', $this->sessionData($session))->assertOk();
        $this->get('/pos/caixa')->assertOk()->assertSee('Contagem cega')->assertDontSee('1150,00 MZN');
        $this->payment($sale, 'cash', '100', ['tendered' => '100'])->assertConflict();
        $this->command('submit-count', $this->sessionData($session) + ['counted' => '1130'])->assertOk()->assertJsonPath('difference_cents', -2000);
        $this->command('close', $this->sessionData($session) + $this->approval())->assertUnprocessable();
        $data = $this->sessionData($session) + ['accept_pending' => 1, 'command_key' => (string) Str::uuid()] + $this->approval();
        $this->command('close', $data)->assertOk();
        $this->command('close', $data)->assertOk();
        $snapshot = $session->fresh()->closing_snapshot;
        $this->assertSame(115000, $snapshot['expected_cents']);
        $this->assertCount(1, $snapshot['pending']);
        $this->get('/pos/fechos/'.$session->id)->assertOk()->assertSee('Fecho da sessão');
        $next = $this->open();
        $this->command('verify', ['payment_id' => $pending, 'verified' => 1, 'evidence' => 'Confirmado após fecho'])->assertOk()->assertJsonPath('after_close', true)->assertJsonPath('verification_session_id', $next->id);
        $this->assertSame($snapshot, $session->fresh()->closing_snapshot);
        $this->assertSame($session->id, PaymentAttempt::find($pending)->cash_session_id);
        $this->assertSame(0, $sale->fresh()->balance());
    }

    public function test_recount_requires_manager_and_old_session_form_is_rejected(): void
    {
        $session = $this->open();
        $this->command('count', $this->sessionData($session))->assertOk();
        $this->command('submit-count', $this->sessionData($session) + ['counted' => '980'])->assertOk();
        $this->command('recount', $this->sessionData($session))->assertUnprocessable();
        $this->command('recount', $this->sessionData($session) + $this->approval())->assertOk();
        $this->assertNull($session->fresh()->counted_cents);
        $this->assertDatabaseHas('audit_events', ['action' => 'pos.cash.counted']);
        $this->command('submit-count', ['session_id' => $session->id + 1, 'version' => $session->fresh()->version, 'counted' => '1000'])->assertConflict();
        $this->command('submit-count', $this->sessionData($session) + ['counted' => '1000'])->assertOk();
        $this->command('close', $this->sessionData($session) + $this->approval())->assertOk();
        $this->assertSame('closed', $session->fresh()->state);
    }

    public function test_authorization_scope_and_html_pages(): void
    {
        $this->get('/pos/catalogo')->assertOk();
        $this->get('/pos/catalogo/'.$this->product->id)->assertOk();
        $this->get('/pos/caixa')->assertOk()->assertSee('Abrir sessão');
        $session = $this->open();
        $this->get('/pos')->assertOk()->assertSee('Novo pedido');
        $sale = $this->sale();
        $this->get('/pos/vendas/'.$sale->id)->assertOk()->assertSee('Registar pagamento');
        $order = $this->command('order')->assertOk()->json('id');
        $this->get('/pos/pedidos/'.$order)->assertOk()->assertSee('Adicionar produtos');
        $this->postJson('/pos/catalogo/price', ['id' => $this->product->id, 'version' => 1, 'unit_price' => '1', 'reason' => 'Sem permissão',
            'current_password' => $this->password, 'command_key' => (string) Str::uuid()])->assertForbidden();
        $foreign = Establishment::create(['code' => 'OTHER', 'name' => 'Outro']);
        $otherUser = $this->user('cashier', $foreign);
        $this->signedIn($otherUser);
        $this->getJson('/pos/vendas/'.$sale->id)->assertForbidden();
        $otherTerminal = Device::create(['establishment_id' => $foreign->id, 'code' => 'POS01', 'name' => 'Outro POS', 'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $this->withSession(['pos_terminal' => ['id' => $otherTerminal->id, 'fingerprint' => $otherTerminal->credential_hash]]);
        $this->getJson('/pos/vendas/'.$sale->id)->assertNotFound();
        $this->getJson('/pos/fechos/'.$session->id)->assertNotFound();
        $this->getJson('/pos/catalogo/'.$this->product->id)->assertNotFound();
    }

    public function test_catalog_management_is_audited_and_stock_profile_cannot_set_price(): void
    {
        $stock = $this->user('stock');
        $this->signedIn($stock);
        $category = $this->postJson('/pos/catalogo/category', ['code' => 'BEBIDA', 'name' => 'Bebidas', 'command_key' => (string) Str::uuid(),
            'current_password' => $this->password])->assertOk()->json('id');
        $data = ['code' => 'AGUA', 'name' => 'Água de ensaio', 'category_id' => $category, 'base_unit' => 'L', 'active' => 1, 'pos_enabled' => 1,
            'reason' => 'Novo produto', 'command_key' => (string) Str::uuid(), 'current_password' => $this->password];
        $product = $this->postJson('/pos/catalogo/product', $data)->assertOk()->json('id');
        $this->postJson('/pos/catalogo/price', ['id' => $product, 'version' => 1, 'unit_price' => '20', 'reason' => 'Preço inicial',
            'command_key' => (string) Str::uuid(), 'current_password' => $this->password])->assertForbidden();
        $this->signedIn($this->manager)->get('/pos/catalogo/'.$product)->assertOk()->assertSee('Definir preço');
        $this->assertDatabaseHas('audit_events', ['action' => 'pos.product.saved', 'target_id' => $product]);
        $this->assertDatabaseMissing('product_prices', ['product_id' => $product]);
        $this->get('/adm/audit?target_type=product&target_id='.$product)->assertOk()->assertSee('Produto atualizado');
        $event = DB::table('audit_events')->where('action', 'pos.product.saved')->where('target_id', $product)->value('id');
        $this->get('/adm/audit/'.$event)->assertOk()->assertSee('Habilitado no POS');
    }

    public function test_pending_sale_and_fractional_quantities_do_not_consume_stock(): void
    {
        $session = $this->open();
        $this->product->update(['base_unit' => 'kg']);
        $order = $this->command('order')->assertOk()->json('id');
        $this->command('line', ['order_id' => $order, 'version' => 1, 'product_id' => $this->product->id, 'quantity' => '0.123456'])->assertOk()->assertJsonPath('total_cents', 8025);
        $this->command('count', $this->sessionData($session))->assertConflict();
        $saleId = $this->command('confirm', ['order_id' => $order, 'version' => 2])->assertOk()->json('id');
        $this->assertDatabaseHas('sale_lines', ['sale_id' => $saleId, 'quantity' => '0.123456']);
        $this->assertDatabaseCount('cash_movements', 1);
        $this->assertSame(0, Sale::find($saleId)->paid_cents);
    }

    public function test_audit_failure_rolls_back_sale_and_order_confirmation(): void
    {
        $this->open();
        $order = $this->command('order')->assertOk()->json('id');
        $this->command('line', ['order_id' => $order, 'version' => 1, 'product_id' => $this->product->id, 'quantity' => '1'])->assertOk();
        DB::listen(function (QueryExecuted $query): void {
            if (str_contains($query->sql, 'insert into `audit_events`') && in_array('pos.sale.confirmed', $query->bindings, true)) {
                throw new \RuntimeException('Falha de auditoria simulada pelo teste');
            }
        });
        $this->command('confirm', ['order_id' => $order, 'version' => 2])->assertStatus(500);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_lines', 0);
        $this->assertDatabaseMissing('pos_commands', ['name' => 'pos.sale.confirmed']);
        $this->assertDatabaseHas('pos_orders', ['id' => $order, 'state' => 'draft', 'version' => 2]);
    }

    public function test_failed_manager_attempts_are_limited_outside_business_transaction(): void
    {
        $invalid = ['opening' => '1000', 'manager_password' => 'invalid-attempt'] + $this->approval();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->command('open', $invalid)->assertUnprocessable();
        }
        $this->command('open', ['opening' => '1000'] + $this->approval())->assertStatus(429);
        $this->assertDatabaseCount('cash_sessions', 0);
        $this->assertDatabaseCount('pos_commands', 0);
        $this->assertDatabaseCount('pos_approvals', 0);
    }
}
