<?php

namespace Tests\Feature;

use App\Models\CashSession;
use App\Models\CashTransfer;
use App\Models\Category;
use App\Models\Device;
use App\Models\Hall;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\RestaurantTable;
use App\Models\Sale;
use App\Models\ServiceAccount;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class PosCashTransferAndDiscountTest extends FoundationTestCase
{
    private User $first;

    private User $second;

    private User $manager;

    private Device $one;

    private Device $two;

    protected function setUp(): void
    {
        parent::setUp();
        $this->first = $this->user();
        $this->second = $this->user();
        $this->manager = $this->user('manager');
        $this->one = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'POS01', 'name' => 'Caixa 1', 'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $this->two = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'POS02', 'name' => 'Caixa 2', 'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
    }

    private function as(User $user, Device $device): void
    {
        $this->signedIn($user)->withSession(['pos_terminal' => ['id' => $device->id, 'fingerprint' => $device->credential_hash]]);
    }

    private function command(string $operation, array $data = []): TestResponse
    {
        return $this->postJson(route('pos.command', $operation), $data + ['command_key' => (string) Str::uuid()]);
    }

    private function approval(?User $approver = null, string $reason = 'Autorizado em ensaio'): array
    {
        return ['manager_username' => ($approver ?? $this->manager)->username, 'manager_password' => $this->password, 'reason' => $reason];
    }

    private function openCash(User $user, Device $device): CashSession
    {
        $this->as($user, $device);

        return CashSession::findOrFail($this->command('open', ['opening' => '1000'] + $this->approval())->assertOk()->json('id'));
    }

    private function expected(CashSession $session): int
    {
        return (int) $session->movements()->sum('amount_cents');
    }

    private function send(CashSession $from, CashSession $to, string $amount): TestResponse
    {
        return $this->command('cash-transfer', ['session_id' => $from->id, 'version' => $from->fresh()->version, 'target_session_id' => $to->id, 'amount' => $amount]
            + $this->approval(reason: 'Troco para o caixa 2'));
    }

    private function resolve(CashTransfer $transfer, string $decision): TestResponse
    {
        return $this->command('cash-transfer-resolve', ['transfer_id' => $transfer->id, 'version' => $transfer->fresh()->version, 'decision' => $decision]);
    }

    public function test_cash_transfer_leaves_on_approval_and_enters_only_when_accepted(): void
    {
        $target = $this->openCash($this->second, $this->two);
        $source = $this->openCash($this->first, $this->one);
        $this->send($source, $target, '1500')->assertConflict();
        $this->command('cash-transfer', ['session_id' => $source->id, 'version' => $source->fresh()->version, 'target_session_id' => $target->id, 'amount' => '300'])->assertUnprocessable();
        $transfer = CashTransfer::findOrFail($this->send($source, $target, '300')->assertOk()->json('transfer_id'));
        $this->assertSame([70000, 100000, 'pending'], [$this->expected($source), $this->expected($target), $transfer->state]);
        $this->command('count', ['session_id' => $source->id, 'version' => $source->fresh()->version])->assertConflict();
        $this->resolve($transfer, 'accept')->assertForbidden();
        $this->get(route('pos.cash'))->assertOk()->assertSee('Por aceitar')->assertDontSee('Contei e aceito');

        $this->as($this->second, $this->two);
        $this->get(route('pos.cash'))->assertOk()->assertSee('Contei e aceito');
        $this->command('count', ['session_id' => $target->id, 'version' => $target->fresh()->version])->assertConflict();
        $this->resolve($transfer, 'accept')->assertOk()->assertJsonPath('state', 'accepted');
        $this->resolve($transfer, 'reject')->assertConflict();
        $this->assertSame([70000, 130000], [$this->expected($source), $this->expected($target)]);

        $this->as($this->first, $this->one);
        $refused = CashTransfer::findOrFail($this->send($source, $target, '100')->assertOk()->json('transfer_id'));
        $this->as($this->second, $this->two);
        $this->resolve($refused, 'reject')->assertOk();
        $this->assertSame([70000, 130000], [$this->expected($source), $this->expected($target)]);
        $this->assertSame(['transfer_out', 'transfer_out', 'transfer_return'], $source->movements()->where('kind', 'like', 'transfer%')->orderBy('id')->pluck('kind')->all());
        $this->as($this->first, $this->one);
        $this->command('count', ['session_id' => $source->id, 'version' => $source->fresh()->version])->assertOk();
    }

    public function test_service_sale_discount_needs_price_authority_and_is_spread_over_lines(): void
    {
        $this->openCash($this->first, $this->one);
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'CAT', 'name' => 'Ensaio']);
        $items = collect([['P01', '100'], ['P02', '50']])->map(function ($row) use ($category) {
            $product = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => $row[0], 'name' => 'Produto '.$row[0], 'base_unit' => 'un', 'active' => true, 'pos_enabled' => true, 'version' => 1]);
            ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $product->id, 'version' => 1, 'unit_price' => $row[1], 'valid_from' => now()->subMinute()]);

            return $product;
        });
        $hall = Hall::create(['establishment_id' => $this->establishment->id, 'code' => 'S01', 'name' => 'Salão']);
        $table = RestaurantTable::create(['establishment_id' => $this->establishment->id, 'hall_id' => $hall->id, 'code' => 'M01', 'name' => 'Mesa 1']);
        $account = ServiceAccount::findOrFail($this->command('table-open', ['tables' => [$table->id]])->json('id'));
        $ids = $items->map(fn ($product) => $this->command('table-item', ['account_id' => $account->id, 'version' => $account->fresh()->version, 'product_id' => $product->id, 'quantity' => '1'])->json('item_id'));
        $sell = fn (array $extra) => $this->command('table-sell', ['account_id' => $account->id, 'version' => $account->fresh()->version,
            'quantities' => [$ids[0] => '1', $ids[1] => '1']] + $extra);

        $sell(['discount_kind' => 'percent', 'discount_value' => '10'])->assertUnprocessable();
        $sell(['discount_kind' => 'percent', 'discount_value' => '10'] + $this->approval($this->first))->assertUnprocessable();
        $sell(['discount_kind' => 'amount', 'discount_value' => '151'] + $this->approval())->assertUnprocessable();
        $this->assertSame(0, Sale::count());
        $sale = Sale::findOrFail($sell(['discount_kind' => 'percent', 'discount_value' => '10'] + $this->approval(reason: 'Cliente habitual'))
            ->assertOk()->assertJsonPath('discount_cents', 1500)->assertJsonPath('total_cents', 13500)->json('id'));
        $this->assertSame([1000, 500], $sale->lines()->orderBy('id')->pluck('discount_cents')->all());
        $this->assertSame([9000, 4500], $sale->lines()->orderBy('id')->pluck('total_cents')->all());
        $this->assertDatabaseHas('pos_approvals', ['operation' => 'service_discount', 'approver_id' => $this->manager->id]);
        $this->get(route('pos.sales.show', $sale))->assertOk()->assertSee('15,00 MZN');
    }
}
