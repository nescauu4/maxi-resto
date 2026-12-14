<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Device;
use App\Models\Hall;
use App\Models\KitchenTicket;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\RestaurantTable;
use App\Models\Sale;
use App\Models\ServiceAccount;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class PosPrintingTest extends FoundationTestCase
{
    private User $cashier;

    private User $manager;

    private User $cook;

    private Device $pos;

    private Device $kds;

    private Sale $sale;

    private KitchenTicket $ticket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cashier = $this->user();
        $this->manager = $this->user('manager');
        $this->cook = $this->user('kitchen');
        $this->pos = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'POS01', 'name' => 'Caixa 1', 'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $this->kds = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'KDS01', 'name' => 'Cozinha', 'kind' => 'KDS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'CAT', 'name' => 'Ensaio']);
        $product = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => 'P01', 'name' => 'Prato de ensaio', 'base_unit' => 'un', 'active' => true, 'pos_enabled' => true, 'version' => 1]);
        ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $product->id, 'version' => 1, 'unit_price' => '350', 'valid_from' => now()->subMinute()]);
        $hall = Hall::create(['establishment_id' => $this->establishment->id, 'code' => 'S01', 'name' => 'Salão']);
        $table = RestaurantTable::create(['establishment_id' => $this->establishment->id, 'hall_id' => $hall->id, 'code' => 'M01', 'name' => 'Mesa 1']);
        $this->asCashier();
        $this->command('open', ['opening' => '1000', 'manager_username' => $this->manager->username, 'manager_password' => $this->password, 'reason' => 'Abertura de ensaio'])->assertOk();
        $account = ServiceAccount::findOrFail($this->command('table-open', ['tables' => [$table->id]])->json('id'));
        $item = $this->command('table-item', ['account_id' => $account->id, 'version' => $account->fresh()->version, 'product_id' => $product->id, 'quantity' => '3', 'note' => 'Bem passado'])->json('item_id');
        $this->ticket = KitchenTicket::findOrFail($this->command('table-send', ['account_id' => $account->id, 'version' => $account->fresh()->version, 'quantities' => [$item => '3']])->json('kitchen_ticket_id'));
        $this->sale = Sale::findOrFail($this->command('table-sell', ['account_id' => $account->id, 'version' => $account->fresh()->version, 'quantities' => [$item => '3']])->json('id'));
        $this->command('payment', ['sale_id' => $this->sale->id, 'version' => $this->sale->fresh()->version, 'method' => 'cash', 'amount' => '1050', 'tendered' => '1100'])->assertOk();
    }

    private function asCashier(): void
    {
        $this->signedIn($this->cashier)->withSession(['pos_terminal' => ['id' => $this->pos->id, 'fingerprint' => $this->pos->credential_hash]]);
    }

    private function asCook(): void
    {
        $this->signedIn($this->cook)->withSession(['kds_display' => ['id' => $this->kds->id, 'fingerprint' => $this->kds->credential_hash]]);
    }

    private function command(string $operation, array $data = []): TestResponse
    {
        return $this->postJson(route('pos.command', $operation), $data + ['command_key' => (string) Str::uuid()]);
    }

    private function printReceipt(array $data = []): TestResponse
    {
        return $this->command('print', ['document_type' => 'sale_receipt', 'document_id' => $this->sale->id] + $data);
    }

    private function recordResult(PrintJob $job, string $state, string $route = 'pos.command'): TestResponse
    {
        return $this->postJson(route($route, 'print-result'), ['document_type' => $job->document_type, 'job_id' => $job->id,
            'version' => $job->fresh()->version, 'state' => $state, 'command_key' => (string) Str::uuid()]);
    }

    public function test_receipt_original_and_identified_reprints_never_touch_the_sale(): void
    {
        $saleVersion = $this->sale->fresh()->version;
        $original = PrintJob::findOrFail($this->printReceipt()->assertOk()->assertJsonPath('copy_kind', 'original')->json('id'));
        $this->get(route('pos.print', $original))->assertOk()->assertSee('COMPROVATIVO INTERNO')->assertSee('Não é fatura nem documento fiscal')
            ->assertSee('Mesa 1')->assertSee('1050,00 MZN')->assertSee('1100,00 MZN / 50,00 MZN')->assertDontSee('REIMPRESSÃO');
        $this->printReceipt()->assertConflict();
        $this->recordResult($original, 'uncertain')->assertOk();
        // An uncertain copy must be checked on paper before another copy.
        $this->printReceipt(['reason' => 'Cliente pediu outra via'])->assertConflict();
        $this->recordResult($original, 'printed')->assertOk()->assertJsonPath('state', 'printed');
        $this->recordResult($original, 'failed')->assertConflict();

        $this->printReceipt()->assertUnprocessable();
        $reprint = PrintJob::findOrFail($this->printReceipt(['reason' => 'Cliente pediu outra via'])->assertOk()->assertJsonPath('copy_kind', 'reprint')->json('id'));
        $this->assertSame([2, $this->pos->id, $this->cashier->id], [$reprint->copy_number, $reprint->device_id, $reprint->requested_by]);
        $this->get(route('pos.print', $reprint))->assertOk()->assertSee('*** REIMPRESSÃO N.º 1 ***');
        $this->get(route('pos.sales.show', $this->sale))->assertOk()->assertSee('Reimpressão n.º 1')->assertSee('Confirmar resultado da impressão');
        $this->assertSame([$saleVersion, 1, 1], [$this->sale->fresh()->version, Sale::count(), $this->sale->payments()->count()]);
        $this->assertDatabaseHas('audit_events', ['action' => 'print.requested', 'target_id' => $reprint->id]);
    }

    public function test_a_copy_that_did_not_print_leaves_the_next_one_as_original(): void
    {
        $first = PrintJob::findOrFail($this->printReceipt()->json('id'));
        $this->recordResult($first, 'failed')->assertOk();
        $this->printReceipt()->assertOk()->assertJsonPath('copy_kind', 'original')->assertJsonPath('copy_number', 2);
    }

    public function test_kitchen_tickets_print_on_the_kds_only(): void
    {
        $this->command('print', ['document_type' => 'kitchen_ticket', 'document_id' => $this->ticket->id])->assertForbidden();
        $this->asCook();
        $data = ['document_type' => 'sale_receipt', 'document_id' => $this->sale->id, 'command_key' => (string) Str::uuid()];
        $this->postJson(route('kds.command', 'print'), $data)->assertForbidden();
        $job = PrintJob::findOrFail($this->postJson(route('kds.command', 'print'), ['document_type' => 'kitchen_ticket', 'document_id' => $this->ticket->id,
            'command_key' => (string) Str::uuid()])->assertOk()->json('id'));
        $this->get(route('kds.print', $job))->assertOk()->assertSee('#'.$this->ticket->number)->assertSee('Bem passado')->assertDontSee('COMPROVATIVO');
        $this->get(route('kds.board'))->assertOk()->assertSee('Impressão: Por confirmar');
        $this->recordResult($job, 'failed', 'kds.command')->assertOk();
        $this->get(route('kds.board'))->assertOk()->assertSee('Impressão: Não saiu');
        $this->get(route('pos.print', $job))->assertForbidden();
    }
}
