<?php

namespace Tests\Feature;

use App\Actions\Mvl\Customer;
use App\Models\Category;
use App\Models\Device;
use App\Models\Establishment;
use App\Models\Hall;
use App\Models\KitchenTicket;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\QrOrder;
use App\Models\QrSession;
use App\Models\RestaurantTable;
use App\Models\Sale;
use App\Models\ServiceAccount;
use App\Models\ServiceItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class MvlQrTest extends FoundationTestCase
{
    private User $admin;

    private User $waiter;

    private User $otherWaiter;

    private User $cashier;

    private User $manager;

    private RestaurantTable $table;

    private Product $product;

    private Device $pos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('admin');
        $this->waiter = $this->user('waiter');
        $this->otherWaiter = $this->user('waiter');
        $this->cashier = $this->user();
        $this->manager = $this->user('manager');
        $this->pos = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'POS01', 'name' => 'POS de ensaio', 'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $hall = Hall::create(['establishment_id' => $this->establishment->id, 'code' => 'S01', 'name' => 'Salão principal']);
        $this->table = RestaurantTable::create(['establishment_id' => $this->establishment->id, 'hall_id' => $hall->id, 'code' => 'M03', 'name' => 'Mesa 3', 'capacity' => 4]);
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'CAT', 'name' => 'Pratos']);
        $this->product = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => 'P02', 'name' => 'Hambúrguer', 'base_unit' => 'un', 'active' => true, 'pos_enabled' => true, 'version' => 1]);
        ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $this->product->id, 'version' => 1, 'unit_price' => '250', 'valid_from' => now()->subMinute()]);
    }

    /** ADM issues the table QR and returns the token printed in it. */
    private function issue(string $reason = 'Primeira emissão do QR da mesa'): string
    {
        $this->signedIn($this->admin)->post(route('adm.qr.change', [$this->table->id, 'emitir']), ['current_password' => $this->password,
            'reason' => $reason, 'version' => $this->table->fresh()->version])->assertRedirect(route('adm.qr.index'));

        return $this->table->fresh()->qr_token;
    }

    /** A phone reading the QR: returns its session token (the cookie). */
    private function scan(string $qr, ?string $cookie = null): string
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->defaultCookies = $cookie ? [Customer::COOKIE => $cookie] : [];
        $response = $this->get(route('cliente.scan', $qr))->assertRedirect(route('cliente.index'));

        return $response->getCookie(Customer::COOKIE)?->getValue() ?? $cookie;
    }

    /** Each phone is its own browser: no staff login and no flash messages from another phone. */
    private function phone(string $cookie): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->defaultCookies = [Customer::COOKIE => $cookie];

        return $this;
    }

    private function order(string $cookie, string $quantity = '2', string $note = 'Bem passado', ?int $priceVersion = 1, ?string $key = null): TestResponse
    {
        return $this->phone($cookie)->post(route('cliente.store'), ['command_key' => $key ?? (string) Str::uuid(),
            'items' => [$this->product->id => ['quantity' => $quantity, 'note' => $note, 'price_version' => $priceVersion]]]);
    }

    private function staff(User $user, string $operation, QrOrder $order, array $data = []): TestResponse
    {
        $this->defaultCookies = [];
        $this->flushSession();

        return $this->signedIn($user)->postJson(route('mvl.command', $operation), $data + ['qr_order_id' => $order->id, 'version' => $order->fresh()->version, 'command_key' => (string) Str::uuid()]);
    }

    public function test_a_qr_order_waits_for_staff_and_one_approval_sends_it_to_the_kitchen(): void
    {
        $qr = $this->issue();
        $this->assertStringNotContainsString($qr, DB::table('audit_events')->where('action', 'tables.qr_issued')->value('context'));
        $this->assertNotSame($qr, DB::table('restaurant_tables')->where('id', $this->table->id)->value('qr_token'));
        $this->signedIn($this->admin)->get(route('adm.qr.print', ['endereco' => 'http://192.168.1.10:8000']))->assertOk()
            ->assertSee('<svg', false)->assertSee('Mesa 3')->assertHeader('Cache-Control', 'no-store, private');

        $cookie = $this->scan($qr);
        $code = QrSession::sole()->code;
        $this->phone($cookie)->get(route('cliente.index'))->assertOk()->assertSee('Mesa 3')->assertSee($code)->assertSee('Hambúrguer')->assertSee('250,00');
        $this->phone($cookie)->post(route('cliente.review'), ['items' => [$this->product->id => ['quantity' => '2', 'note' => 'Bem passado']]])
            ->assertOk()->assertSee('Rever o pedido')->assertSee('500,00')->assertSee('Enviar pedido');

        // TS-25: sent and nobody approves: one pending order, nothing in the kitchen, the table or the cash desk.
        $key = (string) Str::uuid();
        $this->order($cookie, key: $key)->assertRedirect(route('cliente.index'));
        $this->order($cookie, key: $key)->assertRedirect(route('cliente.index'));
        $order = QrOrder::sole();
        $this->assertSame(['pending', 50000], [$order->state, $order->total_cents]);
        $this->assertSame([0, 0, 0, 0, 0], [KitchenTicket::count(), ServiceItem::count(), ServiceAccount::count(), Sale::count(), PaymentAttempt::count()]);
        $this->phone($cookie)->get(route('cliente.live'))->assertOk()->assertSee('Aguarda aprovação')->assertSee('Ainda não foi para a cozinha')->assertDontSee('Em preparação');

        // Staff sees the order with the session code; the cash desk is told in the POS.
        $this->signedIn($this->waiter)->get(route('mvl.index'))->assertOk()->assertSee('Pedidos do cliente (QR) por aprovar')->assertSee('Código '.$code)->assertSee('Bem passado');
        $this->signedIn($this->cashier)->withSession(['pos_terminal' => ['id' => $this->pos->id, 'fingerprint' => $this->pos->credential_hash]])
            ->get(route('pos.tables'))->assertOk()->assertSee('pedido do cliente (QR) por aprovar');

        // TS-26: two waiters approve the same version: one kitchen ticket, the second gets a conflict.
        $version = $order->version;
        $this->signedIn($this->waiter)->postJson(route('mvl.command', 'qr-approve'), ['qr_order_id' => $order->id, 'version' => $version, 'command_key' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('state', 'approved');
        $this->signedIn($this->otherWaiter)->postJson(route('mvl.command', 'qr-approve'), ['qr_order_id' => $order->id, 'version' => $version, 'command_key' => (string) Str::uuid()])
            ->assertConflict()->assertJsonPath('message', 'Este pedido já foi aprovado por '.$this->waiter->name.'.');
        $this->staff($this->otherWaiter, 'qr-approve', $order)->assertConflict();
        $this->assertSame([1, 1, 1], [KitchenTicket::count(), ServiceItem::count(), ServiceAccount::count()]);
        $item = ServiceItem::sole();
        $this->assertSame(['2.000000', '250.000000', 'Bem passado', $this->waiter->id], [$item->quantity, $item->unit_price, $item->note, $item->added_by]);
        $this->assertSame('2.000000', $item->sent_quantity);
        $account = ServiceAccount::sole();
        $this->assertSame([$this->table->id], $account->tables->pluck('id')->all());
        $this->assertSame($account->id, QrSession::sole()->service_account_id);
        $this->phone($cookie)->get(route('cliente.live'))->assertSee('Aprovado · enviado para a cozinha');

        // A second order from the same phone goes to the same table service.
        $this->order($cookie, '1', 'Sem cebola')->assertRedirect();
        $this->staff($this->waiter, 'qr-approve', QrOrder::latest('id')->first())->assertOk()->assertJsonPath('service_account_id', $account->id);
        $this->assertSame([2, 1], [KitchenTicket::count(), ServiceAccount::count()]);
    }

    public function test_a_price_change_goes_back_to_the_customer_before_approval(): void
    {
        $cookie = $this->scan($this->issue());
        // The price changed while the customer was reviewing: nothing is sent, the new price is shown.
        ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $this->product->id, 'version' => 2, 'unit_price' => '260', 'valid_from' => now()->subSecond()]);
        $this->order($cookie)->assertStatus(409)->assertSee('O preço de um ou mais produtos mudou')->assertSee('520,00');
        $this->assertSame(0, QrOrder::count());
        $this->order($cookie, priceVersion: 2)->assertRedirect();
        $order = QrOrder::sole();

        // TS-27: 260,00 becomes 270,00 before approval: the order is not approved at 270,00 silently.
        ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $this->product->id, 'version' => 3, 'unit_price' => '270', 'valid_from' => now()->subSecond()]);
        $this->staff($this->waiter, 'qr-approve', $order)->assertOk()->assertJsonPath('state', 'review');
        $this->assertSame(['review', 54000, 0], [$order->fresh()->state, $order->fresh()->total_cents, KitchenTicket::count()]);
        $this->staff($this->waiter, 'qr-approve', $order)->assertConflict();
        $this->phone($cookie)->get(route('cliente.live'))->assertSee('era 260,00, agora 270,00')->assertSee('Aceitar os novos preços');

        $this->phone($cookie)->post(route('cliente.answer', [$order->id, 'aceitar']), ['version' => $order->fresh()->version])->assertRedirect(route('cliente.index'));
        $this->assertSame('pending', $order->fresh()->state);
        $this->staff($this->waiter, 'qr-approve', $order)->assertOk()->assertJsonPath('state', 'approved');
        $this->assertSame(['270.000000', 54000], [ServiceItem::sole()->unit_price, ServiceItem::sole()->total_cents]);
    }

    public function test_each_phone_sees_only_its_own_orders_and_an_ended_session_cannot_order(): void
    {
        $qr = $this->issue();
        $alice = $this->scan($qr);
        $bruno = $this->scan($qr);
        $this->assertNotSame($alice, $bruno);
        $this->assertSame($alice, $this->scan($qr, $alice));
        $this->order($alice, '1', 'Nota privada da Alice')->assertRedirect();
        $aliceOrder = QrOrder::sole();

        // TS-28: Bruno knows the id of Alice's order: refused without revealing it; his list has only his orders.
        $this->phone($bruno)->get(route('cliente.index'))->assertOk()->assertDontSee('Nota privada da Alice')->assertDontSee($aliceOrder->reference());
        $this->phone($bruno)->post(route('cliente.answer', [$aliceOrder->id, 'retirar']), ['version' => 1])->assertNotFound();
        $this->phone($bruno)->post(route('cliente.answer', [$aliceOrder->id, 'aceitar']), ['version' => 1])->assertNotFound();
        $this->assertSame('pending', $aliceOrder->fresh()->state);
        // RN-20: the QR gives no staff access.
        $this->phone($bruno)->get(route('mvl.index'))->assertRedirect(route('login'));
        $this->phone($bruno)->post(route('mvl.command', 'qr-approve'), ['qr_order_id' => $aliceOrder->id, 'version' => 1])->assertRedirect(route('login'));
        $this->phone($bruno)->get(route('pos.tables'))->assertRedirect(route('login'));

        // Refused with a reason the customer reads; withdrawn by the customer; limits per session.
        $this->staff($this->waiter, 'qr-reject', $aliceOrder, ['reason' => ''])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->staff($this->waiter, 'qr-reject', $aliceOrder, ['reason' => 'Acabou o pão de hambúrguer'])->assertOk();
        $this->phone($alice)->get(route('cliente.live'))->assertSee('Recusado')->assertSee('Acabou o pão de hambúrguer');
        $this->order($bruno, '1', 'Primeiro')->assertRedirect();
        $withdrawn = QrOrder::latest('id')->first();
        $this->phone($bruno)->post(route('cliente.answer', [$withdrawn->id, 'retirar']), ['version' => 1])->assertRedirect();
        $this->staff($this->waiter, 'qr-approve', $withdrawn)->assertConflict();
        foreach (range(1, 3) as $n) {
            $this->order($bruno, '1', 'Espera '.$n)->assertRedirect();
        }
        $this->order($bruno, '1', 'Quarto')->assertRedirect(route('cliente.index'))->assertSessionHas('error');
        $this->assertSame(0, QrOrder::where('qr_session_id', QrSession::where('token_hash', hash('sha256', $bruno))->value('id'))->whereHas('lines', fn ($q) => $q->where('note', 'Quarto'))->count());

        // TS-29: Bruno's first order is approved; the cash desk closes the table. His old cookie neither orders nor reads.
        $first = QrOrder::whereHas('lines', fn ($q) => $q->where('note', 'Espera 1'))->sole();
        $this->staff($this->waiter, 'qr-approve', $first)->assertOk();
        $account = ServiceAccount::sole();
        $this->closeTable($account);
        $this->phone($bruno)->get(route('cliente.index'))->assertOk()->assertSee('O atendimento da mesa foi encerrado')->assertDontSee('Espera 1');
        $this->phone($bruno)->get(route('cliente.live'))->assertOk()->assertDontSee('Espera 1');
        $before = QrOrder::count();
        $this->order($bruno, '1', 'Depois do fecho')->assertRedirect(route('cliente.index'));
        $this->assertSame($before, QrOrder::count());
        $this->assertSame(['expired', 'expired'], QrOrder::whereHas('lines', fn ($q) => $q->whereIn('note', ['Espera 2', 'Espera 3']))->pluck('state')->all());
        // Alice never had an order approved: her session ended when the table was released.
        $this->phone($alice)->get(route('cliente.index'))->assertSee('A mesa foi libertada');
        // Reading the QR again starts a new session that does not inherit the previous orders.
        $fresh = $this->scan($qr, $bruno);
        $this->assertNotSame($bruno, $fresh);
        $this->phone($fresh)->get(route('cliente.index'))->assertOk()->assertSee('Ainda não fez pedidos')->assertDontSee('Espera 1');
    }

    public function test_renewing_the_qr_ends_unconfirmed_sessions_and_other_restaurants_have_no_access(): void
    {
        $old = $this->issue();
        $cookie = $this->scan($old);
        $this->order($cookie)->assertRedirect();
        $order = QrOrder::sole();
        $this->signedIn($this->admin)->post(route('adm.qr.change', [$this->table->id, 'emitir']), ['current_password' => 'errada', 'reason' => 'Renovação', 'version' => $this->table->fresh()->version])
            ->assertSessionHasErrors('current_password');
        $new = $this->issue('QR fotografado por terceiros');
        $this->assertNotSame($old, $new);
        $this->app['auth']->forgetGuards();
        $this->get(route('cliente.scan', $old))->assertNotFound()->assertSee('não é válido');
        $this->phone($cookie)->get(route('cliente.index'))->assertSee('O código QR da mesa foi renovado');
        $this->assertSame('expired', $order->fresh()->state);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'tables.qr_issued')->where('context', 'like', '%QR fotografado%')->count());

        // Waiters and cashiers do not manage QR codes; another restaurant cannot see or approve these orders.
        $this->signedIn($this->waiter)->get(route('adm.qr.index'))->assertForbidden();
        $this->order($this->scan($new))->assertRedirect();
        $pending = QrOrder::where('state', 'pending')->sole();
        $other = Establishment::create(['code' => 'OUT', 'name' => 'Outro restaurante']);
        $stranger = $this->user('waiter', $other);
        $this->flushSession();
        $this->signedIn($stranger)->get(route('mvl.index'))->assertOk()->assertDontSee($pending->reference());
        $this->staff($stranger, 'qr-approve', $pending)->assertNotFound();
        $this->assertSame(0, KitchenTicket::count());
        $this->signedIn($this->admin)->post(route('adm.qr.change', [$this->table->id, 'revogar']), ['current_password' => $this->password, 'reason' => 'Mesa retirada do salão', 'version' => $this->table->fresh()->version])
            ->assertRedirect();
        $this->app['auth']->forgetGuards();
        $this->get(route('cliente.scan', $new))->assertNotFound();
    }

    /** The cash desk sells and pays everything, the kitchen delivers, and the table is closed. */
    private function closeTable(ServiceAccount $account): void
    {
        $terminal = ['pos_terminal' => ['id' => $this->pos->id, 'fingerprint' => $this->pos->credential_hash]];
        $pos = fn (string $operation, array $data) => $this->signedIn($this->cashier)->withSession($terminal)
            ->postJson(route('pos.command', $operation), $data + ['command_key' => (string) Str::uuid()]);
        $this->defaultCookies = [];
        $pos('open', ['opening' => '1000', 'manager_username' => $this->manager->username, 'manager_password' => $this->password, 'reason' => 'Abertura de ensaio'])->assertOk();
        foreach (KitchenTicket::all() as $ticket) {
            $ticket->update(['state' => 'ready', 'ready_at' => now()]);
            $this->signedIn($this->waiter)->postJson(route('mvl.command', 'kitchen-deliver'), ['ticket_id' => $ticket->id, 'version' => $ticket->fresh()->version, 'account_id' => $account->id, 'command_key' => (string) Str::uuid()])->assertOk();
        }
        $quantities = $account->items()->get()->mapWithKeys(fn ($item) => [$item->id => (string) $item->remaining()])->all();
        $sale = $pos('table-sell', ['quantities' => $quantities, 'account_id' => $account->id, 'version' => $account->fresh()->version])->assertOk()->json('id');
        $amount = number_format(Sale::findOrFail($sale)->total_cents / 100, 2, '.', '');
        $pos('payment', ['sale_id' => $sale, 'version' => Sale::findOrFail($sale)->version, 'method' => 'cash', 'amount' => $amount, 'tendered' => $amount])->assertOk();
        $pos('table-close', ['account_id' => $account->id, 'version' => $account->fresh()->version])->assertOk();
        $this->assertSame('closed', $account->fresh()->state);
    }
}
