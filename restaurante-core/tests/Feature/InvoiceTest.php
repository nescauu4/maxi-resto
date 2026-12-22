<?php

namespace Tests\Feature;

use App\Actions\Printing\PrintQueue;
use App\Actions\Printing\PrintTransport;
use App\Models\Category;
use App\Models\Device;
use App\Models\Invoice;
use App\Models\InvoiceSeries;
use App\Models\InvoiceSetting;
use App\Models\PrinterSetting;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ReceivingAccount;
use App\Models\Sale;
use App\Models\TaxRate;
use App\Models\User;
use App\Support\EscPos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use LogicException;

/** DEC-026: fiscal data, invoices issued on settlement, credit notes, copies, list and accountant file. */
class InvoiceTest extends FoundationTestCase
{
    private User $admin;

    private User $cashier;

    private User $manager;

    private Device $pos;

    private Product $product;

    private Product $water;

    private ReceivingAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('admin');
        $this->cashier = $this->user();
        $this->manager = $this->user('manager');
        $this->pos = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'POS01', 'name' => 'Caixa 1', 'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'CAT', 'name' => 'Ensaio']);
        $product = function (string $code, string $name, string $price) use ($category) {
            $record = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => $code, 'name' => $name,
                'base_unit' => 'un', 'active' => true, 'pos_enabled' => true, 'version' => 1]);
            ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $record->id, 'version' => 1, 'unit_price' => $price, 'valid_from' => now()->subMinute()]);

            return $record;
        };
        $this->product = $product('P01', 'Feijoada à moda', '350');
        $this->water = $product('P02', 'Água', '50');
        $this->account = ReceivingAccount::create(['establishment_id' => $this->establishment->id, 'code' => 'MP', 'method' => 'mpesa', 'name' => 'M-Pesa no POS']);
    }

    private function asCashier(): static
    {
        $this->flushSession();

        return $this->signedIn($this->cashier)->withSession(['pos_terminal' => ['id' => $this->pos->id, 'fingerprint' => $this->pos->credential_hash]]);
    }

    private function asAdmin(): static
    {
        $this->flushSession();

        return $this->signedIn($this->admin);
    }

    private function command(string $operation, array $data = []): TestResponse
    {
        return $this->asCashier()->postJson(route('pos.command', $operation), $data + ['command_key' => (string) Str::uuid()]);
    }

    private function approval(): array
    {
        return ['manager_username' => $this->manager->username, 'manager_password' => $this->password, 'reason' => 'Operação autorizada em ensaio'];
    }

    private function configure(array $data = []): TestResponse
    {
        return $this->asAdmin()->from(route('adm.invoicing'))->put(route('adm.invoicing.update'), $data + ['version' => InvoiceSetting::value('version') ?? 0,
            'legal_name' => 'Sabores de Ensaio, Lda', 'nuit' => '400 123 456', 'address' => 'Av. de Ensaio 10, Maputo', 'charges_vat' => '1', 'standard_rate' => '16',
            'default_tax_rate_id' => InvoiceSetting::value('default_tax_rate_id'), 'enabled' => '1', 'reason' => 'Dados fornecidos pelo contabilista', 'current_password' => $this->password]);
    }

    private function openTill(): void
    {
        $this->command('open', ['opening' => '1000'] + $this->approval())->assertOk();
    }

    /** @param array<string, string> $lines Quantity by product code. */
    private function sale(array $lines, ?string $discount = null): Sale
    {
        $order = $this->command('order')->assertOk()->json('id');
        $version = 1;
        foreach ($lines as $code => $quantity) {
            $this->command('line', ['order_id' => $order, 'version' => $version++, 'product_id' => Product::where('code', $code)->value('id'), 'quantity' => $quantity])->assertOk();
        }
        if ($discount !== null) {
            $this->command('discount', ['order_id' => $order, 'version' => $version++, 'discount_kind' => 'amount', 'discount_value' => $discount] + $this->approval())->assertOk();
        }

        return Sale::findOrFail($this->command('confirm', ['order_id' => $order, 'version' => $version])->assertOk()->json('id'));
    }

    private function pay(Sale $sale, string $amount, array $data = []): TestResponse
    {
        return $this->command('payment', $data + ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'method' => 'cash', 'amount' => $amount, 'tendered' => $amount]);
    }

    private function goLive(): void
    {
        $this->establishment->update(['live_at' => now()]);
    }

    public function test_only_the_administrator_configures_and_nothing_is_issued_before(): void
    {
        $this->openTill();
        $sale = $this->sale(['P01' => '1']);
        $this->pay($sale, '350')->assertOk()->assertJsonMissingPath('invoice');
        $this->assertSame(0, Invoice::count());
        $this->asCashier()->get(route('pos.sales.show', $sale))->assertOk()->assertDontSee('data-invoice', false)->assertSee('Imprimir comprovativo');
        $this->command('invoice', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version])->assertConflict();

        $this->flushSession();
        $this->signedIn($this->manager)->get(route('adm.invoicing'))->assertForbidden();
        $this->asAdmin()->get(route('adm.invoicing'))->assertOk()->assertSee('Não estão a sair faturas');
        $this->configure(['current_password' => 'errada'])->assertSessionHasErrors('current_password');
        $this->configure(['nuit' => '12345'])->assertSessionHasErrors('nuit');
        $this->configure(['charges_vat' => '0'])->assertSessionHasErrors('vat_note');
        $this->assertSame(0, InvoiceSetting::count());
        $this->configure()->assertSessionHasNoErrors()->assertRedirect(route('adm.invoicing'));
        $this->assertSame(['name' => 'IVA 16%', 'rate_bp' => 1600], TaxRate::sole()->only(['name', 'rate_bp']));
        $this->assertSame('400123456', InvoiceSetting::sole()->nuit);
        $this->configure(['version' => 0])->assertConflict();
        $audit = json_decode(DB::table('audit_events')->where('action', 'invoicing.updated')->sole()->context, true);
        $this->assertSame(['400123456', 'IVA 16%'], [$audit['after']['nuit'], $audit['after']['default_rate']]);
        $this->asAdmin()->get(route('adm.invoicing'))->assertOk()->assertSee('As faturas saem em ensaio')->assertSee('IVA 16%');
    }

    public function test_a_settled_sale_gets_one_numbered_invoice_with_the_vat_inside_the_price(): void
    {
        $this->configure()->assertSessionHasNoErrors();
        $this->openTill();
        $sale = $this->sale(['P01' => '2', 'P02' => '1'], '50');
        $this->pay($sale, '400', ['invoice_name' => 'Empresa Cliente, Lda', 'invoice_nuit' => '500 111 222', 'invoice_address' => 'Matola'])->assertOk()->assertJsonMissingPath('invoice');
        $this->pay($sale, '300', ['tendered' => '500', 'invoice_name' => 'Empresa Cliente, Lda', 'invoice_nuit' => '500111222', 'invoice_address' => 'Matola'])
            ->assertOk()->assertJsonPath('invoice', 'ENSAIO FT '.now('Africa/Maputo')->year.'/1');

        $invoice = Invoice::with('lines')->sole();
        // 700,00 with 16% inside: 603,45 + 96,55.
        $this->assertSame([70000, 60345, 9655, 70000], [$invoice->total_cents, $invoice->net_cents, $invoice->tax_cents, $invoice->paid_cents]);
        $this->assertSame([60345, 9655, 5000], [$invoice->lines->sum('net_cents'), $invoice->lines->sum('tax_cents'), $invoice->lines->sum('discount_cents')]);
        $this->assertSame(['Sabores de Ensaio, Lda', '400123456', 'Empresa Cliente, Lda', '500111222', 'Matola'],
            [$invoice->issuer_name, $invoice->issuer_nuit, $invoice->customer_name, $invoice->customer_nuit, $invoice->customer_address]);
        $this->assertSame([40000, 30000], array_column($invoice->payments, 'cents'));
        $this->assertFalse($invoice->live);

        // The document keeps what it said when the product and the settings change.
        $this->product->update(['name' => 'Outro nome']);
        $this->configure(['legal_name' => 'Outra Firma, Lda'])->assertSessionHasNoErrors();
        $this->assertSame(['Feijoada à moda', 'Sabores de Ensaio, Lda'], [$invoice->fresh()->lines->first()->name, $invoice->fresh()->issuer_name]);
        foreach ([fn () => $invoice->update(['total_cents' => 1]), fn () => $invoice->delete(), fn () => $invoice->lines->first()->update(['name' => 'x'])] as $change) {
            $this->assertThrows($change, LogicException::class);
        }

        $second = $this->sale(['P02' => '1']);
        $this->pay($second, '50')->assertOk()->assertJsonPath('invoice', 'ENSAIO FT '.now('Africa/Maputo')->year.'/2');
        $this->command('invoice', ['sale_id' => $second->id, 'version' => $second->fresh()->version])->assertConflict();
        $this->asCashier()->get(route('pos.sales.show', $second))->assertOk()->assertSee('Consumidor final')->assertSee('Corrigir nome ou NUIT')->assertSee('Não substitui a fatura.');
    }

    public function test_digital_payment_is_invoiced_when_confirmed_and_repeating_the_command_issues_nothing_more(): void
    {
        $this->configure();
        $this->openTill();
        $sale = $this->sale(['P01' => '1']);
        $payment = $this->pay($sale, '350', ['method' => 'mpesa', 'account_id' => $this->account->id, 'external_reference' => 'TALAO1', 'invoice_name' => 'Cliente do POS'])
            ->assertOk()->assertJsonMissingPath('invoice')->json('payment_id');
        $this->assertSame(0, Invoice::count());
        $verify = ['payment_id' => $payment, 'verified' => 1, 'evidence' => 'Talão do terminal POS aprovado', 'command_key' => (string) Str::uuid()];
        $this->command('verify', $verify)->assertOk()->assertJsonStructure(['invoice']);
        $this->command('verify', $verify)->assertOk();
        $invoice = Invoice::sole();
        $this->assertSame(['Cliente do POS', 'mpesa', 'TALAO1'], [$invoice->customer_name, $invoice->payments[0]['method'], $invoice->payments[0]['reference']]);
        $this->pay($this->sale(['P01' => '1']), '350', ['invoice_nuit' => '500111222'])->assertJsonValidationErrors('invoice_name');
    }

    public function test_returns_issue_credit_notes_that_add_up_to_the_invoice(): void
    {
        $this->configure();
        $this->asAdmin()->post(route('adm.invoicing.rates.store'), ['name' => 'Isento', 'rate' => '0', 'reason' => 'Taxa de ensaio'])->assertSessionHasErrors('note');
        $this->asAdmin()->post(route('adm.invoicing.rates.store'), ['name' => 'Isento', 'rate' => '0', 'note' => 'Isento nos termos de ensaio', 'reason' => 'Taxa de ensaio'])->assertSessionHasNoErrors();
        $this->water->update(['tax_rate_id' => TaxRate::where('name', 'Isento')->value('id')]);
        $this->openTill();
        $sale = $this->sale(['P01' => '3', 'P02' => '2']);
        $this->pay($sale, '1150')->assertOk();
        $invoice = Invoice::with('lines')->sole();
        // 1050,00 at 16% = 905,17 + 144,83; the water adds 100,00 without IVA.
        $this->assertSame([115000, 100517, 14483], [$invoice->total_cents, $invoice->net_cents, $invoice->tax_cents]);
        $this->assertSame(['Isento nos termos de ensaio'], array_values(array_filter(array_column($invoice->taxes, 'note'))));

        $adjust = fn (array $data) => $this->command('adjust', $data + ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'physical_state' => 'not_used'] + $this->approval());
        $meal = $sale->lines()->where('product_id', $this->product->id)->value('id');
        $adjust(['kind' => 'return', 'line_id' => $meal, 'quantity' => '1'])->assertOk()->assertJsonPath('credit_note', 'ENSAIO NC '.now('Africa/Maputo')->year.'/1');
        $note = Invoice::with('lines')->where('kind', 'credit_note')->sole();
        $this->assertSame([$invoice->id, 35000, 30172, 4828], [$note->credited_invoice_id, $note->total_cents, $note->net_cents, $note->tax_cents]);
        $adjust(['kind' => 'cancel'])->assertOk();
        $notes = Invoice::where('kind', 'credit_note')->get();
        $this->assertSame([115000, 100517, 14483], [$notes->sum('total_cents'), $notes->sum('net_cents'), $notes->sum('tax_cents')]);
        $this->assertSame(0, $invoice->fresh()->outstanding());
        $this->assertSame(1, Invoice::where('kind', 'invoice')->count(), 'Uma venda cancelada não volta a ter fatura.');

        // Returned before the invoice: only what is left is invoiced, and the correction itself settles the sale.
        $other = $this->sale(['P01' => '2']);
        $this->pay($other, '350')->assertOk()->assertJsonMissingPath('invoice');
        $this->command('adjust', ['sale_id' => $other->id, 'version' => $other->fresh()->version, 'kind' => 'return', 'line_id' => $other->lines()->value('id'), 'quantity' => '1',
            'physical_state' => 'not_used'] + $this->approval())->assertOk()->assertJsonPath('invoice', 'ENSAIO FT '.now('Africa/Maputo')->year.'/2');
        $this->assertSame(['35000', '1.000000'], [(string) Invoice::latest('id')->first()->total_cents, Invoice::latest('id')->first()->lines->sole()->quantity]);
    }

    public function test_wrong_customer_data_is_corrected_by_a_credit_note_and_a_new_invoice(): void
    {
        $this->configure();
        $this->openTill();
        $sale = $this->sale(['P01' => '1']);
        $this->pay($sale, '350')->assertOk();
        $data = fn () => ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'invoice_name' => 'Empresa Certa, Lda', 'invoice_nuit' => '500333444'];
        $this->command('invoice-replace', $data())->assertUnprocessable();
        $this->command('invoice-replace', ['invoice_name' => null, 'invoice_nuit' => null] + $data() + $this->approval())->assertConflict();
        $this->command('invoice-replace', $data() + $this->approval())->assertOk()->assertJsonStructure(['invoice', 'credit_note']);
        $documents = Invoice::with('lines')->orderBy('id')->get();
        $this->assertSame(['invoice', 'credit_note', 'invoice'], $documents->pluck('kind')->all());
        $this->assertSame([null, null, '500333444'], $documents->pluck('customer_nuit')->all());
        $this->assertSame([0, 35000], [$documents[0]->outstanding(), $documents[2]->outstanding()]);

        // A later return credits the new invoice, not the cancelled one.
        $this->command('adjust', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'kind' => 'cancel', 'physical_state' => 'not_used'] + $this->approval())->assertOk();
        $this->assertSame($documents[2]->id, Invoice::latest('id')->first()->credited_invoice_id);
        $this->asCashier()->get(route('pos.sales.show', $sale))->assertOk()->assertSee('anulada por nota de crédito')->assertDontSee('Corrigir nome ou NUIT');
    }

    public function test_real_invoices_need_the_authorization_and_have_their_own_series(): void
    {
        $this->configure();
        $this->openTill();
        $this->pay($this->sale(['P02' => '1']), '50')->assertOk();
        $this->goLive();
        $sale = $this->sale(['P02' => '1']);
        $this->pay($sale, '50')->assertOk()->assertJsonMissingPath('invoice');
        $this->asCashier()->get(route('pos.sales.show', $sale))->assertOk()->assertSee('Falta a referência da autorização')->assertDontSee('Modo ensaio');
        $this->configure()->assertSessionHasErrors('authorization');
        $this->configure(['authorization' => 'Despacho de ensaio 1/2026'])->assertSessionHasNoErrors();
        $year = now('Africa/Maputo')->year;
        $this->asAdmin()->get(route('erp.invoices'))->assertOk()->assertSee('Vendas pagas sem fatura')->assertSee('#'.$sale->id);
        $this->command('invoice', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version])->assertOk()->assertJsonPath('invoice', 'FT '.$year.'/1');
        $invoice = Invoice::latest('id')->first();
        $this->assertTrue($invoice->live);
        $this->assertSame('Despacho de ensaio 1/2026', $invoice->authorization);
        $this->asAdmin()->get(route('erp.invoices.show', $invoice))->assertOk()->assertSee('Processada por computador')->assertSee('Despacho de ensaio 1/2026')->assertDontSee('ENSAIO');

        // A clock set back would break the order of the numbers: the sale goes on, the invoice waits.
        InvoiceSeries::where('live', true)->update(['last_issued_at' => now()->addHour()]);
        $late = $this->sale(['P02' => '1']);
        $this->pay($late, '50')->assertOk()->assertJsonMissingPath('invoice');
        $this->asCashier()->get(route('pos.sales.show', $late))->assertSee('O relógio do servidor está atrasado');
        InvoiceSeries::where('live', true)->update(['last_issued_at' => now()->subMinute()]);
        $this->command('invoice', ['sale_id' => $late->id, 'version' => $late->fresh()->version])->assertOk()->assertJsonPath('invoice', 'FT '.$year.'/2');
    }

    public function test_restaurant_without_vat_prints_the_note_and_no_tax(): void
    {
        $this->configure(['charges_vat' => '0', 'vat_note' => 'Menção de ensaio sem IVA'])->assertSessionHasNoErrors();
        $this->openTill();
        $this->pay($this->sale(['P01' => '1']), '350')->assertOk();
        $invoice = Invoice::sole();
        $this->assertSame([35000, 35000, 0], [$invoice->total_cents, $invoice->net_cents, $invoice->tax_cents]);
        $this->asAdmin()->get(route('erp.invoices.show', $invoice))->assertOk()->assertSee('Menção de ensaio sem IVA')->assertDontSee('com IVA incluído');
    }

    public function test_copies_in_the_browser_and_in_the_thermal_printer(): void
    {
        $this->configure();
        $this->openTill();
        $sale = $this->sale(['P01' => '1']);
        $this->pay($sale, '350', ['tendered' => '500'])->assertOk();
        $invoice = Invoice::sole();
        $print = ['document_type' => 'invoice', 'document_id' => $invoice->id];
        $job = $this->command('print', $print)->assertOk()->json('id');
        $this->asCashier()->get(route('pos.print', $job))->assertOk()->assertSee('Sem valor fiscal')->assertSee('NUIT 400123456')->assertSee('301,72')->assertSee('48,28')
            ->assertSeeInOrder(['Dinheiro', 'Entregue', '500,00 MZN', 'Troco', '150,00 MZN'])->assertSee('Processada por computador')->assertSee('print-paper', false);
        $this->asCashier()->get(route('pos.print', [$job, 'papel' => 'a4']))->assertOk()->assertSee('print-a4', false)->assertSee('Valor sem IVA')->assertSee('Original');
        $this->command('print-result', ['document_type' => 'invoice', 'job_id' => $job, 'version' => 1, 'state' => 'printed'])->assertOk();
        $this->command('print', $print)->assertJsonValidationErrors('reason');

        // With a thermal printer the invoice goes to the queue by itself.
        $printer = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'PRN01', 'name' => 'Impressora do caixa', 'kind' => 'PRINT', 'active' => true]);
        PrinterSetting::create(['establishment_id' => $this->establishment->id, 'device_id' => $printer->id, 'connection' => 'network', 'target' => '192.168.1.50:9100',
            'columns' => 42, 'encoding' => 'cp860', 'cut' => true, 'kitchen_auto' => false, 'version' => 1, 'updated_by' => $this->admin->id]);
        $this->pos->update(['printer_id' => $printer->id]);
        $sent = [];
        $this->app->instance(PrintTransport::class, new class($sent) implements PrintTransport
        {
            public function __construct(public array &$sent) {}

            public function send(PrinterSetting $setting, string $bytes): array
            {
                $this->sent[] = $bytes;

                return ['written' => strlen($bytes), 'error' => null];
            }
        });
        $this->pay($this->sale(['P01' => '1']), '350', ['invoice_name' => 'João Cliente', 'invoice_nuit' => '500111222'])->assertOk();
        $this->assertSame(['invoice', 'auto', 'queued'], array_values(PrintJob::latest('id')->first()->only(['document_type', 'origin', 'state'])));
        app(PrintQueue::class)->work();
        $this->assertCount(1, $sent);
        foreach (['FATURA', 'ENSAIO FT '.now('Africa/Maputo')->year.'/2', 'NUIT 400123456', 'João Cliente', 'NUIT: 500111222', 'Feijoada à moda', 'IVA 16%', '48,28 MZN', '301,72 MZN', 'Processada por computador', 'SEM VALOR FISCAL'] as $text) {
            $this->assertStringContainsString(EscPos::encode($text, 'cp860'), $sent[0]);
        }
    }

    public function test_the_month_list_and_the_accountant_file(): void
    {
        $this->configure();
        $this->openTill();
        $sale = $this->sale(['P01' => '2']);
        $this->pay($sale, '700', ['invoice_name' => '=Fórmula, Lda'])->assertOk();
        $this->command('adjust', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'kind' => 'return', 'line_id' => $sale->lines()->value('id'), 'quantity' => '1',
            'physical_state' => 'not_used'] + $this->approval())->assertOk();
        $this->flushSession();
        $this->signedIn($this->cashier)->get(route('erp.invoices'))->assertForbidden();
        $this->asAdmin()->get(route('erp.invoices'))->assertOk()->assertSee('350,00 MZN')->assertSee('301,72 MZN')->assertSee('48,28 MZN')->assertSee('-350,00 MZN');
        $this->asAdmin()->get(route('erp.invoices', ['mes' => '2020-01']))->assertOk()->assertSee('Sem faturas neste mês.');
        $csv = $this->asAdmin()->post(route('erp.invoices.export'), ['mes' => now('Africa/Maputo')->format('Y-m')])->assertOk()->streamedContent();
        $rows = array_map(fn (string $line) => str_getcsv($line, ';', '"', ''), explode("\n", trim($csv)));
        $this->assertCount(3, $rows);
        $this->assertSame(['Fatura', 'sim', "'=Fórmula, Lda", '603,45', '96,55', '700,00'], [$rows[1][0], $rows[1][2], $rows[1][7], $rows[1][10], $rows[1][11], $rows[1][12]]);
        $this->assertSame(['Nota de crédito', '-301,73', '-48,27', '-350,00', $rows[1][1]], [$rows[2][0], $rows[2][10], $rows[2][11], $rows[2][12], $rows[2][13]]);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'invoices.exported')->count());
    }
}
