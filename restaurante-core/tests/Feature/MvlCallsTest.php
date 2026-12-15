<?php

namespace Tests\Feature;

use App\Actions\Mvl\Customer;
use App\Models\Category;
use App\Models\Device;
use App\Models\Establishment;
use App\Models\Hall;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\QrCall;
use App\Models\QrOrder;
use App\Models\QrSession;
use App\Models\RestaurantTable;
use App\Models\Sale;
use App\Models\ServiceAccount;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class MvlCallsTest extends FoundationTestCase
{
    private User $ana;

    private User $bento;

    private User $cashier;

    private RestaurantTable $table;

    private Product $product;

    private Device $pos;

    private string $qr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = $this->user('waiter');
        $this->ana->update(['name' => 'Ana Garçom']);
        $this->bento = $this->user('waiter');
        $this->cashier = $this->user();
        $this->pos = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'POS01', 'name' => 'POS de ensaio', 'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $hall = Hall::create(['establishment_id' => $this->establishment->id, 'code' => 'S01', 'name' => 'Salão principal']);
        $this->table = RestaurantTable::create(['establishment_id' => $this->establishment->id, 'hall_id' => $hall->id, 'code' => 'M05', 'name' => 'Mesa 5', 'capacity' => 4]);
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'CAT', 'name' => 'Pratos']);
        $this->product = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => 'P02', 'name' => 'Hambúrguer', 'base_unit' => 'un', 'active' => true, 'pos_enabled' => true, 'version' => 1]);
        ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $this->product->id, 'version' => 1, 'unit_price' => '250', 'valid_from' => now()->subMinute()]);
        $admin = $this->user('admin');
        $this->signedIn($admin)->post(route('adm.qr.change', [$this->table->id, 'emitir']), ['current_password' => $this->password, 'reason' => 'Primeira emissão', 'version' => 1])->assertRedirect();
        $this->qr = $this->table->fresh()->qr_token;
    }

    private function scan(): string
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->defaultCookies = [];

        return $this->get(route('cliente.scan', $this->qr))->assertRedirect()->getCookie(Customer::COOKIE)->getValue();
    }

    private function phone(string $cookie): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->defaultCookies = [Customer::COOKIE => $cookie];

        return $this;
    }

    private function staff(User $user, string $operation, QrCall $call, ?int $version = null): TestResponse
    {
        $this->defaultCookies = [];
        $this->flushSession();

        return $this->signedIn($user)->postJson(route('mvl.command', $operation), ['call_id' => $call->id, 'version' => $version ?? $call->fresh()->version, 'command_key' => (string) Str::uuid()]);
    }

    public function test_a_repeated_call_stays_one_call_and_only_one_waiter_takes_it(): void
    {
        $cookie = $this->scan();
        $this->phone($cookie)->get(route('cliente.index'))->assertSee('Chamar o garçom')->assertSee('Pedir a conta');
        // TS-30: the customer calls twice while the call is open: one call, the second press says so.
        $this->phone($cookie)->post(route('cliente.call', 'garcom'))->assertRedirect(route('cliente.index'))->assertSessionHas('status', 'Garçom chamado. Vai ver aqui quando alguém aceitar.');
        $this->phone($cookie)->post(route('cliente.call', 'garcom'))->assertSessionHas('status', 'A chamada já tinha sido feita e continua ativa. Não é preciso repetir.');
        $call = QrCall::sole();
        $this->assertSame(['open', 'waiter'], [$call->state, $call->kind]);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'mvl.qr.call.created')->count());
        // A raw second active call of the same kind is refused by the database itself.
        $this->assertThrows(fn () => DB::transaction(fn () => QrCall::create($call->only(['establishment_id', 'qr_session_id', 'restaurant_table_id', 'kind']) + ['state' => 'open', 'created_at' => now()])), QueryException::class);

        $this->flushSession();
        $this->signedIn($this->bento)->get(route('mvl.index'))->assertOk()->assertSee('Chamadas dos clientes · 1')->assertSee('Chamada do garçom')->assertSee('Vou eu');
        $this->signedIn($this->cashier)->withSession(['pos_terminal' => ['id' => $this->pos->id, 'fingerprint' => $this->pos->credential_hash]])
            ->get(route('pos.tables'))->assertSee('chamada de clientes sem resposta');

        // Two waiters accept the same version: one responsible; the other sees who took it.
        $version = $call->version;
        $this->staff($this->ana, 'call-accept', $call, $version)->assertOk()->assertJsonPath('state', 'accepted');
        $this->staff($this->bento, 'call-accept', $call, $version)->assertConflict()->assertJsonPath('message', 'Esta chamada já foi aceite por Ana Garçom.');
        $this->staff($this->bento, 'call-accept', $call)->assertConflict()->assertJsonPath('message', 'Esta chamada já foi aceite por Ana Garçom.');
        $this->assertSame($this->ana->id, $call->fresh()->accepted_by);
        $this->flushSession();
        $this->signedIn($this->bento)->get(route('mvl.index'))->assertSee('Aceite por')->assertSee('Ana Garçom')->assertSee('Concluída');
        $this->phone($cookie)->get(route('cliente.live'))->assertSee('Um garçom vem a caminho')->assertDontSee('Ana Garçom');
        // Accepted: the customer can no longer cancel it, and repeating still gives the same call.
        $this->phone($cookie)->post(route('cliente.call.cancel', $call->id), ['version' => $call->fresh()->version])->assertSessionHas('error', 'Um garçom já aceitou a chamada e vem a caminho.');
        $this->phone($cookie)->post(route('cliente.call', 'garcom'));
        $this->assertSame(1, QrCall::count());

        $this->staff($this->bento, 'call-done', $call)->assertOk();
        $this->assertSame(['done', $this->bento->id, $this->ana->id], [$call->fresh()->state, $call->fresh()->done_by, $call->fresh()->accepted_by]);
        $this->staff($this->ana, 'call-done', $call)->assertConflict();
        $this->phone($cookie)->get(route('cliente.live'))->assertSee('Atendida');
        // A new call after the first was answered is a new call.
        $this->phone($cookie)->post(route('cliente.call', 'garcom'))->assertSessionHas('status', fn ($status) => str_contains($status, 'Garçom chamado'));
        $this->assertSame(2, QrCall::count());
        $this->flushSession();
        $this->signedIn($this->ana)->get(route('mvl.index'))->assertSee('Chamadas dos clientes · 1');
    }

    public function test_a_bill_call_tells_the_cash_desk_without_charging(): void
    {
        $cookie = $this->scan();
        $this->phone($cookie)->post(route('cliente.store'), ['command_key' => (string) Str::uuid(), 'items' => [$this->product->id => ['quantity' => '1', 'price_version' => 1]]])->assertRedirect();
        $order = QrOrder::sole();
        $this->flushSession();
        $this->defaultCookies = [];
        $this->signedIn($this->ana)->postJson(route('mvl.command', 'qr-approve'), ['qr_order_id' => $order->id, 'version' => $order->version, 'command_key' => (string) Str::uuid()])->assertOk();
        $account = ServiceAccount::sole();

        // The waiter and the bill calls are separate: one active of each kind.
        $this->phone($cookie)->post(route('cliente.call', 'garcom'));
        $this->phone($cookie)->post(route('cliente.call', 'conta'))->assertSessionHas('status', fn ($status) => str_contains($status, 'Conta pedida'));
        $this->phone($cookie)->post(route('cliente.call', 'conta'));
        $this->assertSame(['bill', 'waiter'], QrCall::pluck('kind')->sort()->values()->all());
        $bill = QrCall::where('kind', 'bill')->sole();
        $this->assertNull($account->fresh()->bill_requested_at);

        $this->staff($this->ana, 'call-accept', $bill)->assertOk()->assertJsonPath('bill_forwarded_to', $account->id);
        $this->assertSame($this->ana->id, $account->fresh()->bill_requested_by);
        $this->assertSame([0, 0], [Sale::count(), PaymentAttempt::count()]);
        $this->flushSession();
        $this->signedIn($this->cashier)->withSession(['pos_terminal' => ['id' => $this->pos->id, 'fingerprint' => $this->pos->credential_hash]])
            ->get(route('pos.tables.show', $account->id))->assertOk()->assertSee('Conta pedida pelo MVL')->assertSee('Ana Garçom');
        // The customer sees the call, never the table bill.
        $this->phone($cookie)->get(route('cliente.live'))->assertSee('Pedir a conta')->assertSee('Um garçom vem a caminho')->assertDontSee('Conta pedida pelo MVL');
    }

    public function test_calls_are_cancelled_limited_and_end_with_the_session(): void
    {
        $alice = $this->scan();
        $bruno = $this->scan();
        $this->phone($alice)->post(route('cliente.call', 'garcom'));
        $call = QrCall::sole();
        // Only the phone that called can cancel it.
        $this->phone($bruno)->post(route('cliente.call.cancel', $call->id), ['version' => 1])->assertNotFound();
        $this->phone($bruno)->get(route('cliente.live'))->assertDontSee('Chamadas');
        $this->phone($alice)->post(route('cliente.call.cancel', $call->id), ['version' => 1])->assertSessionHas('status', 'Chamada cancelada.');
        $this->assertSame('cancelled', $call->fresh()->state);
        $this->staff($this->ana, 'call-accept', $call)->assertConflict()->assertJsonPath('message', 'O cliente cancelou esta chamada.');

        // Staff permissions and restaurant scope.
        $this->phone($bruno)->post(route('cliente.call', 'garcom'));
        $open = QrCall::where('state', 'open')->sole();
        $this->staff($this->user('kitchen'), 'call-accept', $open)->assertForbidden();
        $this->staff($this->user('waiter', Establishment::create(['code' => 'OUT', 'name' => 'Outro restaurante'])), 'call-accept', $open)->assertNotFound();
        $this->phone($bruno)->post(route('mvl.command', 'call-accept'), ['call_id' => $open->id, 'version' => 1])->assertRedirect(route('login'));

        // Limit per phone and hour, counting cancelled calls.
        foreach (range(1, Customer::MAX_CALLS_PER_HOUR - 1) as $n) {
            $this->phone($alice)->post(route('cliente.call', 'garcom'));
            $this->phone($alice)->post(route('cliente.call.cancel', QrCall::latest('id')->value('id')), ['version' => 1]);
        }
        $this->phone($alice)->post(route('cliente.call', 'garcom'))->assertSessionHas('error', fn ($error) => str_contains($error, 'muitas chamadas'));
        $this->assertSame(Customer::MAX_CALLS_PER_HOUR, QrCall::where('qr_session_id', QrSession::where('token_hash', hash('sha256', $alice))->value('id'))->count());

        // The session ends (QR renewed for unconfirmed sessions): its open call expires and leaves the staff list.
        $this->flushSession();
        $this->signedIn($this->user('admin'))->post(route('adm.qr.change', [$this->table->id, 'emitir']), ['current_password' => $this->password, 'reason' => 'Renovação do QR', 'version' => $this->table->fresh()->version])->assertRedirect();
        $this->assertSame('expired', $open->fresh()->state);
        $this->flushSession();
        $this->signedIn($this->ana)->get(route('mvl.index'))->assertDontSee('Chamadas dos clientes');
        $this->phone($bruno)->post(route('cliente.call', 'garcom'))->assertRedirect(route('cliente.index'));
        $this->assertSame(0, QrCall::whereIn('state', QrCall::ACTIVE)->count());
    }
}
