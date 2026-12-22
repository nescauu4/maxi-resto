<?php

namespace Tests\Feature;

use App\Actions\Printing\PrintQueue;
use App\Actions\Printing\PrintTransport;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Category;
use App\Models\Device;
use App\Models\Hall;
use App\Models\KitchenTicket;
use App\Models\PaymentAttempt;
use App\Models\PrinterSetting;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ReceivingAccount;
use App\Models\RestaurantTable;
use App\Models\Sale;
use App\Models\ServiceAccount;
use App\Models\User;
use App\Support\EscPos;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class PrintQueueTest extends FoundationTestCase
{
    private User $admin;

    private User $cashier;

    private User $manager;

    private User $cook;

    private Device $pos;

    private Device $kds;

    private Device $receiptPrinter;

    private Device $kitchenPrinter;

    private Product $product;

    private RestaurantTable $table;

    /** @var array{results: list<array{written: int, error: ?string}|null>, sent: list<string>} */
    private array $fake = ['results' => [], 'sent' => []];

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('admin');
        $this->cashier = $this->user();
        $this->manager = $this->user('manager');
        $this->cook = $this->user('kitchen');
        $device = fn (string $code, string $name, string $kind) => Device::create(['establishment_id' => $this->establishment->id, 'code' => $code, 'name' => $name,
            'kind' => $kind, 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $this->pos = $device('POS01', 'Caixa 1', 'POS');
        $this->kds = $device('KDS01', 'Cozinha', 'KDS');
        $this->receiptPrinter = $device('PRN01', 'Impressora do caixa', 'PRINT');
        $this->kitchenPrinter = $device('PRN02', 'Impressora da cozinha', 'PRINT');
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'CAT', 'name' => 'Ensaio']);
        $this->product = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => 'P01', 'name' => 'Feijoada à moda',
            'base_unit' => 'un', 'active' => true, 'pos_enabled' => true, 'version' => 1]);
        ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $this->product->id, 'version' => 1, 'unit_price' => '350', 'valid_from' => now()->subMinute()]);
        $hall = Hall::create(['establishment_id' => $this->establishment->id, 'code' => 'S01', 'name' => 'Salão']);
        $this->table = RestaurantTable::create(['establishment_id' => $this->establishment->id, 'hall_id' => $hall->id, 'code' => 'M01', 'name' => 'Mesa 1']);
    }

    private function asAdmin(): static
    {
        $this->flushSession();

        return $this->signedIn($this->admin);
    }

    private function asCashier(): static
    {
        $this->flushSession();

        return $this->signedIn($this->cashier)->withSession(['pos_terminal' => ['id' => $this->pos->id, 'fingerprint' => $this->pos->credential_hash]]);
    }

    private function asCook(): static
    {
        $this->flushSession();

        return $this->signedIn($this->cook)->withSession(['kds_display' => ['id' => $this->kds->id, 'fingerprint' => $this->kds->credential_hash]]);
    }

    private function command(string $operation, array $data = [], string $route = 'pos.command'): TestResponse
    {
        return $this->postJson(route($route, $operation), $data + ['command_key' => (string) Str::uuid()]);
    }

    private function configure(Device $printer, array $data = []): TestResponse
    {
        return $this->asAdmin()->post(route('adm.printers.configure', $printer->id), $data + ['version' => $printer->printerSetting()->value('version') ?? 0,
            'connection' => 'network', 'target' => '192.168.1.50:9100', 'columns' => 42, 'encoding' => 'cp860', 'cut' => '1', 'reason' => 'Impressora instalada no balcão']);
    }

    private function assign(Device $terminal, ?Device $printer): TestResponse
    {
        return $this->asAdmin()->post(route('adm.printers.assign', $terminal->id), ['version' => $terminal->fresh()->version, 'printer_id' => $printer?->id,
            'reason' => 'Ligar o terminal à impressora']);
    }

    /** The print service with a transport that records what it was given and answers as told. */
    private function fakeTransport(): void
    {
        $test = $this;
        $this->app->instance(PrintTransport::class, new class($test) implements PrintTransport
        {
            public function __construct(private PrintQueueTest $test) {}

            public function send(PrinterSetting $setting, string $bytes): array
            {
                return $this->test->fakeSend($bytes);
            }
        });
    }

    /** @return array{written: int, error: ?string} */
    public function fakeSend(string $bytes): array
    {
        $this->fake['sent'][] = $bytes;
        $result = array_shift($this->fake['results']);

        return $result ?? ['written' => strlen($bytes), 'error' => null];
    }

    private function work(): array
    {
        return app(PrintQueue::class)->work();
    }

    /** Opens a table, sends 2 items to the kitchen, sells and pays them: returns [ticket, sale]. */
    private function serveAndPay(): array
    {
        $this->asCashier();
        $this->command('open', ['opening' => '1000', 'manager_username' => $this->manager->username, 'manager_password' => $this->password, 'reason' => 'Abertura de ensaio'])->assertOk();
        $account = ServiceAccount::findOrFail($this->command('table-open', ['tables' => [$this->table->id]])->json('id'));
        $item = $this->command('table-item', ['account_id' => $account->id, 'version' => $account->fresh()->version, 'product_id' => $this->product->id, 'quantity' => '2', 'note' => 'Sem picante'])->json('item_id');
        $ticket = KitchenTicket::findOrFail($this->command('table-send', ['account_id' => $account->id, 'version' => $account->fresh()->version, 'quantities' => [$item => '2']])->json('kitchen_ticket_id'));
        $sale = Sale::findOrFail($this->command('table-sell', ['account_id' => $account->id, 'version' => $account->fresh()->version, 'quantities' => [$item => '2']])->json('id'));
        $this->command('payment', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'method' => 'cash', 'amount' => '700', 'tendered' => '1000'])->assertOk();

        return [$ticket, $sale];
    }

    public function test_receipts_go_through_the_queue_to_a_network_printer_and_reprints_are_marked(): void
    {
        $this->configure($this->receiptPrinter)->assertRedirect(route('adm.printers.index'));
        $this->assign($this->pos, $this->receiptPrinter)->assertRedirect(route('adm.printers.index'));
        // A real TCP listener stands in for the printer (the ADM only accepts private network addresses).
        $server = stream_socket_server('tcp://127.0.0.1:0', $code, $message);
        $port = (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1);
        PrinterSetting::where('device_id', $this->receiptPrinter->id)->update(['target' => '127.0.0.1:'.$port]);
        [, $sale] = $this->serveAndPay();
        $this->asCashier()->get(route('pos.sales.show', $sale))->assertOk()->assertSee('Sai na impressora Impressora do caixa');

        $first = PrintJob::findOrFail($this->command('print', ['document_type' => 'sale_receipt', 'document_id' => $sale->id])->assertOk()
            ->assertJsonPath('queued', true)->assertJsonPath('copy_kind', 'original')->json('id'));
        $this->assertSame(['queued', $this->receiptPrinter->id, $this->pos->id], [$first->state, $first->printer_id, $first->device_id]);
        $this->command('print', ['document_type' => 'sale_receipt', 'document_id' => $sale->id])->assertConflict();

        $this->artisan('impressao:agente', ['--uma-vez' => true])->assertSuccessful();
        $this->assertSame('sent', $first->fresh()->state);
        $paper = stream_get_contents(stream_socket_accept($server, 2));
        $this->assertStringStartsWith("\x1B@\x1Bt\x03", $paper);
        foreach (['COMPROVATIVO INTERNO', 'N'."\x84".'o '."\x82".' fatura nem documento fiscal', '2 Feijoada '."\x85".' moda', '700,00 MZN', '1000,00 MZN / 300,00 MZN', 'Original'] as $text) {
            $this->assertStringContainsString($text, $paper);
        }
        $this->assertStringEndsWith("\x1DVB\x00", $paper);

        // «Enviado» counts as printed: the next copy is an identified reprint with a reason.
        $this->command('print', ['document_type' => 'sale_receipt', 'document_id' => $sale->id])->assertUnprocessable();
        $reprint = PrintJob::findOrFail($this->command('print', ['document_type' => 'sale_receipt', 'document_id' => $sale->id, 'reason' => 'Cliente pediu outra via'])
            ->assertOk()->assertJsonPath('copy_kind', 'reprint')->json('id'));
        $this->work();
        $paper = stream_get_contents(stream_socket_accept($server, 2));
        $this->assertStringContainsString(EscPos::encode('*** REIMPRESSÃO N.º 1 ***', 'cp860'), $paper);
        // The paper did not come out: recorded by the cashier, with who and when.
        $this->command('print-result', ['document_type' => 'sale_receipt', 'job_id' => $reprint->id, 'version' => $reprint->fresh()->version, 'state' => 'failed'])
            ->assertOk()->assertJsonPath('state', 'failed');
        $this->assertSame($this->cashier->id, $reprint->fresh()->resolved_by);
        fclose($server);

        $this->asCashier()->get(route('pos.sales.show', $sale))->assertOk()->assertSee('Enviado à impressora (Impressora do caixa)', false)->assertSee('Reimprimir comprovativo');
        $this->assertSame([1, 1, 2], [Sale::count(), PaymentAttempt::where('sale_id', $sale->id)->count(), $sale->fresh()->version]);
    }

    public function test_an_unreachable_printer_is_retried_and_an_interrupted_send_is_never_repeated(): void
    {
        $this->fakeTransport();
        $this->configure($this->receiptPrinter);
        $this->assign($this->pos, $this->receiptPrinter);
        [, $sale] = $this->serveAndPay();
        $receipt = fn (array $data = []) => $this->asCashier()->command('print', ['document_type' => 'sale_receipt', 'document_id' => $sale->id] + $data);

        // Nothing reaches the printer: tried again a few times, then «Não saiu»; the next copy is still the original.
        $first = PrintJob::findOrFail($receipt()->json('id'));
        $this->fake['results'] = array_fill(0, PrintQueue::MAX_ATTEMPTS, ['written' => 0, 'error' => 'Sem ligação à impressora (Connection refused).']);
        $this->assertSame(1, $this->work()['retry']);
        $this->assertSame(['queued', 1, 'Sem ligação à impressora (Connection refused).'], [$first->fresh()->state, $first->fresh()->attempts, $first->fresh()->last_error]);
        $this->assertSame(0, $this->work()['retry'], 'Waits before trying again.');
        for ($i = 1; $i < PrintQueue::MAX_ATTEMPTS; $i++) {
            $this->travel(30)->seconds();
            $this->work();
        }
        $this->assertSame(['failed', PrintQueue::MAX_ATTEMPTS], [$first->fresh()->state, $first->fresh()->attempts]);
        $second = PrintJob::findOrFail($receipt()->assertJsonPath('copy_kind', 'original')->assertJsonPath('copy_number', 2)->json('id'));

        // TS-53: the printer took part of the copy and the connection dropped: uncertain, not sent again by itself.
        $this->fake['results'] = [['written' => 10, 'error' => 'A impressora deixou de responder durante o envio.']];
        $sends = count($this->fake['sent']);
        $this->assertSame(1, $this->work()['uncertain']);
        $this->assertSame('uncertain', $second->fresh()->state);
        $this->work();
        $this->assertCount($sends + 1, $this->fake['sent']);
        $receipt(['reason' => 'Cliente pediu outra via'])->assertConflict();
        $this->asCashier()->get(route('pos.print', $second))->assertOk()->assertSee('Parte da cópia pode ter saído')->assertDontSee('data-print-now', false);
        $this->asCashier()->command('print-result', ['document_type' => 'sale_receipt', 'job_id' => $second->id, 'version' => $second->fresh()->version, 'state' => 'printed'])->assertOk();
        $third = PrintJob::findOrFail($receipt(['reason' => 'Cliente pediu outra via'])->assertJsonPath('copy_kind', 'reprint')->json('id'));

        // The service stopped while sending: after a minute the copy is uncertain and the printer is not called again.
        $third->update(['state' => 'sending', 'claimed_at' => now()->subMinutes(2), 'attempts' => 1]);
        $this->asCashier()->command('print-result', ['document_type' => 'sale_receipt', 'job_id' => $third->id, 'version' => $third->fresh()->version, 'state' => 'failed'])->assertConflict();
        $sends = count($this->fake['sent']);
        $this->assertSame(1, $this->work()['uncertain']);
        $this->assertSame('uncertain', $third->fresh()->state);
        $this->assertStringContainsString('parou durante o envio', $third->fresh()->last_error);
        $this->assertCount($sends, $this->fake['sent']);

        // A queued copy can be cancelled before the service takes it; a disabled printer fails its queue.
        $this->asCashier()->command('print-result', ['document_type' => 'sale_receipt', 'job_id' => $third->id, 'version' => $third->fresh()->version, 'state' => 'failed'])->assertOk();
        $fourth = PrintJob::findOrFail($receipt(['reason' => 'Cliente pediu outra via'])->json('id'));
        $this->asCashier()->command('print-result', ['document_type' => 'sale_receipt', 'job_id' => $fourth->id, 'version' => $fourth->fresh()->version, 'state' => 'printed'])->assertConflict();
        $this->asCashier()->command('print-result', ['document_type' => 'sale_receipt', 'job_id' => $fourth->id, 'version' => $fourth->fresh()->version, 'state' => 'failed'])->assertOk();
        $fifth = PrintJob::findOrFail($receipt(['reason' => 'Cliente pediu outra via'])->json('id'));
        $this->receiptPrinter->update(['active' => false]);
        $this->work();
        $this->assertSame('failed', $fifth->fresh()->state);
        $this->assertSame([1, 1], [Sale::count(), PaymentAttempt::where('sale_id', $sale->id)->count()]);
        // With the printer inactive the POS goes back to the browser.
        $this->asCashier()->command('print', ['document_type' => 'sale_receipt', 'document_id' => $sale->id, 'reason' => 'Cliente pediu outra via'])->assertJsonMissingPath('queued');
    }

    public function test_the_kitchen_printer_prints_each_ticket_sent_to_the_kitchen(): void
    {
        $this->fakeTransport();
        $this->configure($this->kitchenPrinter, ['kitchen_auto' => '1', 'columns' => 32, 'encoding' => 'ascii', 'reason' => 'Impressora da cozinha'])->assertSessionHasNoErrors();
        $this->configure($this->receiptPrinter, ['kitchen_auto' => '1'])->assertSessionHasErrors('kitchen_auto');
        [$ticket] = $this->serveAndPay();
        $ticketVersion = $ticket->fresh()->version;
        // Receipt copies of a sale whose id equals the ticket's are another document: the KDS must not show them.
        foreach ([1 => 'printed', 2 => 'pending'] as $copy => $state) {
            PrintJob::create(['establishment_id' => $this->establishment->id, 'document_type' => 'sale_receipt', 'document_id' => $ticket->id, 'copy_number' => $copy,
                'copy_kind' => $copy === 1 ? 'original' : 'reprint', 'state' => $state, 'requested_by' => $this->cashier->id, 'device_id' => $this->pos->id, 'requested_at' => now()]);
        }

        $job = PrintJob::where('document_type', 'kitchen_ticket')->where('document_id', $ticket->id)->sole();
        $this->assertSame(['queued', 'auto', 'original', $this->kitchenPrinter->id, null, null, $this->cashier->id],
            [$job->state, $job->origin, $job->copy_kind, $job->printer_id, $job->device_id, $job->command_id, $job->requested_by]);
        $this->asCook()->get(route('kds.board'))->assertOk()->assertSee('Na fila da impressora');
        $this->work();
        $paper = $this->fake['sent'][0];
        $this->assertStringStartsWith("\x1B@", $paper);
        $this->assertStringNotContainsString("\x1Bt", $paper, 'No code page without accents.');
        foreach (["\x1D!\x11#".$ticket->number, '2 x Feijoada a moda', '>> Sem picante', 'Mesa 1'] as $text) {
            $this->assertStringContainsString($text, $paper);
        }
        foreach (explode("\n", preg_replace('/\x1B@|\x1B[Etd].|\x1D!.|\x1DVB./s', '', $paper)) as $row) {
            $this->assertLessThanOrEqual(32, strlen($row), 'Each row fits the 58 mm paper: '.$row);
        }

        // The KDS with this printer reprints through the queue, marked as a reprint.
        $this->assign($this->kds, $this->kitchenPrinter);
        $this->asCook()->get(route('kds.board'))->assertOk()->assertSee('Enviado à impressora')->assertSee('Reimprimir')->assertDontSee('data-kds-print', false);
        $this->asCook()->command('print', ['document_type' => 'kitchen_ticket', 'document_id' => $ticket->id, 'reason' => 'Reimpressão pedida na cozinha'], 'kds.command')
            ->assertOk()->assertJsonPath('queued', true)->assertJsonPath('copy_kind', 'reprint');
        $this->work();
        $this->assertStringContainsString('*** REIMPRESSAO N.o 1 ***', $this->fake['sent'][1]);
        // Printing never changes the kitchen ticket.
        $this->assertSame([$ticketVersion, 2], [$ticket->fresh()->version, PrintJob::where('document_type', 'kitchen_ticket')->count()]);
    }

    public function test_printers_are_configured_by_the_administrator_with_safe_addresses_and_a_test_page(): void
    {
        $this->asCashier()->get(route('adm.printers.index'))->assertForbidden();
        $this->asAdmin()->get(route('adm.printers.index'))->assertOk()->assertSee('O serviço de impressão não está a correr')->assertSee('Por configurar');

        foreach (['8.8.8.8:9100', '127.0.0.1:9100', '192.168.1.50:3306', '192.168.1.50:99999', 'impressora;rm -rf'] as $target) {
            $this->configure($this->receiptPrinter, ['target' => $target])->assertSessionHasErrors('target');
        }
        foreach (['\\\\SERVIDOR\\Recibos\\..\\segredo.txt', 'C:\\Windows\\win.ini', '\\\\SERVIDOR'] as $target) {
            $this->configure($this->receiptPrinter, ['connection' => 'share', 'target' => $target])->assertSessionHasErrors('target');
        }
        $this->configure($this->receiptPrinter, ['connection' => 'share', 'target' => '\\\\SERVIDOR\\Recibos'])->assertSessionHasNoErrors();
        $this->configure($this->receiptPrinter, ['version' => 0])->assertStatus(409);
        $this->configure($this->receiptPrinter)->assertSessionHasNoErrors();
        $this->assertSame(['192.168.1.50:9100', 2], [$this->receiptPrinter->printerSetting()->value('target'), $this->receiptPrinter->printerSetting()->value('version')]);
        $this->assertDatabaseHas('audit_events', ['action' => 'printers.configured', 'target_id' => $this->receiptPrinter->id]);

        // Only active, configured printers can be chosen, and only for POS/KDS.
        $this->assign($this->pos, $this->kitchenPrinter)->assertSessionHasErrors('printer_id');
        $this->asAdmin()->post(route('adm.printers.assign', $this->receiptPrinter->id), ['version' => 1, 'printer_id' => $this->receiptPrinter->id, 'reason' => 'Ligar à impressora'])->assertNotFound();
        $this->assign($this->pos, $this->receiptPrinter)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_events', ['action' => 'devices.printer_assigned', 'target_id' => $this->pos->id]);

        $this->fakeTransport();
        $this->asAdmin()->post(route('adm.printers.test', $this->kitchenPrinter->id))->assertStatus(409);
        $this->asAdmin()->post(route('adm.printers.test', $this->receiptPrinter->id))->assertRedirect(route('adm.printers.index'))
            ->assertSessionHas('status', fn (string $status) => str_contains($status, 'não está a correr'));
        $this->asAdmin()->post(route('adm.printers.test', $this->receiptPrinter->id))->assertStatus(409);
        $this->work();
        $this->assertStringContainsString(str_repeat('1234567890', 4).'12'."\n", $this->fake['sent'][0]);
        $this->assertStringContainsString(EscPos::encode('áàâã éê í óôõ ú ç', 'cp860'), $this->fake['sent'][0]);
        $this->asAdmin()->get(route('adm.printers.index'))->assertOk()->assertSee('A correr')->assertSee('Página de teste')->assertSee('Enviado à impressora');
        $this->asAdmin()->post(route('adm.printers.test', $this->receiptPrinter->id))->assertRedirect();
        $this->assertSame(['original', 'original'], PrintJob::where('document_type', 'printer_test')->pluck('copy_kind')->all());
        $this->assertDatabaseHas('audit_events', ['action' => 'printers.test_requested']);
        Cache::forget(PrintQueue::HEARTBEAT);
    }

    public function test_the_cash_drawer_opens_with_cash_only_at_once_and_by_hand_with_approval(): void
    {
        $this->fakeTransport();
        $approval = ['manager_username' => $this->manager->username, 'manager_password' => $this->password, 'reason' => 'Dar troco a um cliente'];
        $this->configure($this->receiptPrinter, ['drawer_pin' => '3'])->assertSessionHasErrors('drawer_pin');
        $this->configure($this->receiptPrinter)->assertSessionHasNoErrors();
        $this->assign($this->pos, $this->receiptPrinter)->assertSessionHasNoErrors();
        [, $sale] = $this->serveAndPay();
        $this->assertSame(0, PrintJob::count(), 'Sem gaveta configurada nada é enviado.');
        $session = CashSession::sole();
        $drawer = fn (array $data = []) => $this->asCashier()->command('drawer', $data + ['session_id' => $session->id, 'version' => $session->fresh()->version]);
        $drawer($approval)->assertConflict();
        $this->asAdmin()->post(route('adm.printers.drawer', $this->receiptPrinter->id))->assertConflict();

        $this->configure($this->receiptPrinter, ['drawer_pin' => '2'])->assertSessionHasNoErrors();
        $pulse = "\x1B@\x1Bt\x03\x1Bp\x00\x19\xFA";
        $this->asAdmin()->get(route('adm.printers.index'))->assertOk()->assertSee('Abre a gaveta do dinheiro')->assertSee('Testar gaveta');
        $this->asAdmin()->post(route('adm.printers.drawer', $this->receiptPrinter->id))->assertRedirect();
        $this->assertSame(1, $this->work()['sent']);
        $this->assertSame($pulse, end($this->fake['sent']));

        // Money in, money out and the count open it; a payment on the POS terminal does not.
        $move = fn (string $kind) => $this->asCashier()->command('move', ['session_id' => $session->id, 'version' => $session->fresh()->version, 'kind' => $kind, 'amount' => '100'] + $approval)->assertOk();
        $move('supply');
        $move('withdrawal');
        $this->assertSame(2, $this->work()['sent']);
        $order = $this->command('order')->json('id');
        $this->command('line', ['order_id' => $order, 'version' => 1, 'product_id' => $this->product->id, 'quantity' => '2']);
        $digital = $this->command('confirm', ['order_id' => $order, 'version' => 2])->assertOk()->json('id');
        $account = ReceivingAccount::create(['establishment_id' => $this->establishment->id, 'code' => 'MP', 'method' => 'mpesa', 'name' => 'M-Pesa']);
        $this->command('payment', ['sale_id' => $digital, 'version' => 1, 'method' => 'mpesa', 'amount' => '350', 'account_id' => $account->id, 'external_reference' => 'TALAO1'])->assertOk();
        $this->assertSame(0, $this->work()['sent']);
        $payment = ['sale_id' => $digital, 'version' => 2, 'method' => 'cash', 'amount' => '350', 'tendered' => '350', 'command_key' => (string) Str::uuid()];
        $this->command('payment', $payment)->assertOk();
        $this->command('payment', $payment)->assertOk();
        $this->assertSame(1, $this->work()['sent'], 'Repetir o mesmo pedido não volta a abrir a gaveta.');

        // By hand: approval, reason and audit; the balance stays the same.
        $drawer()->assertUnprocessable();
        $drawer($approval)->assertOk()->assertJson(['drawer' => true]);
        $this->assertSame(1, $this->work()['sent']);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'pos.drawer.opened')->count());
        $this->assertSame(5, CashMovement::count());
        $this->asCashier()->get(route('pos.cash'))->assertOk()->assertSee('Abrir gaveta');

        // A printer that is switched off never opens the drawer later on.
        $this->fake['results'] = [['written' => 0, 'error' => 'A impressora não respondeu.']];
        $drawer($approval)->assertOk();
        $this->assertSame(1, $this->work()['retry']);
        $attempts = count($this->fake['sent']);
        $this->travel(PrintQueue::DRAWER_SECONDS + 1)->seconds();
        $this->assertSame(0, $this->work()['sent']);
        $this->assertCount($attempts, $this->fake['sent']);
        $this->assertSame(['failed', 'A impressora não respondeu a tempo: a gaveta não abriu.'], array_values(PrintJob::latest('id')->first()->only(['state', 'last_error'])));

        $this->asCashier()->command('count', ['session_id' => $session->id, 'version' => $session->fresh()->version])->assertOk();
        $this->assertSame(1, $this->work()['sent']);
    }
}
