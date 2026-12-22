<?php

namespace Tests\Feature;

use App\Actions\Erp\FinanceReport;
use App\Actions\Erp\Reports;
use App\Models\Category;
use App\Models\Device;
use App\Models\Establishment;
use App\Models\PosOrder;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ReceivingAccount;
use App\Models\RecipeVersion;
use App\Models\Sale;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\StockLot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class ErpReportsTest extends FoundationTestCase
{
    private User $manager;

    private User $finance;

    private User $stock;

    private User $cashier;

    private Device $pos;

    private StockLocation $kitchen;

    /** @var array<string, Product> */
    private array $products = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = $this->user('manager');
        $this->finance = $this->user('finance');
        $this->stock = $this->user('stock');
        $this->cashier = $this->user();
        $this->pos = Device::create(['establishment_id' => $this->establishment->id, 'code' => 'POS01', 'name' => 'POS de ensaio', 'kind' => 'POS', 'active' => true, 'credential_hash' => hash('sha256', Str::random(64))]);
        $this->kitchen = StockLocation::create(['establishment_id' => $this->establishment->id, 'code' => 'COZ', 'name' => 'Cozinha', 'kind' => 'kitchen']);
        $category = Category::create(['establishment_id' => $this->establishment->id, 'code' => 'CAT', 'name' => 'Ensaio']);
        foreach ([
            ['I01', 'Carne', 'kg', true, null], ['B01', 'Refrigerante', 'un', true, '60'], ['B02', 'Água', 'un', true, '50'],
            ['P02', 'Hambúrguer', 'un', false, '300'], ['P04', 'Salada', 'un', false, '100'],
        ] as [$code, $name, $unit, $tracked, $price]) {
            $this->products[$code] = Product::create(['establishment_id' => $this->establishment->id, 'category_id' => $category->id, 'code' => $code, 'name' => $name,
                'base_unit' => $unit, 'active' => true, 'pos_enabled' => $price !== null, 'version' => 1, 'stock_tracked' => $tracked, 'stock_location_id' => $this->kitchen->id]);
            if ($price) {
                ProductPrice::create(['establishment_id' => $this->establishment->id, 'product_id' => $this->products[$code]->id, 'version' => 1, 'unit_price' => $price, 'valid_from' => now()->subMinute()]);
            }
        }
        $this->pos('open', ['opening' => '1000'] + $this->approval())->assertOk();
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

    private function opening(string $code, string $quantity, string $cost, ?string $expires = null): void
    {
        $this->erp($this->stock, 'entry', ['origin' => 'opening', 'product_id' => $this->products[$code]->id, 'location_id' => $this->kitchen->id,
            'quantity' => $quantity, 'unit_cost' => $cost, 'expires_at' => $expires] + $this->approval('Inventário de abertura'))->assertOk();
    }

    /** @param  array<string, string>  $lines */
    private function sale(array $lines): Sale
    {
        $order = $this->pos('order')->assertOk()->json('id');
        foreach ($lines as $code => $quantity) {
            $this->pos('line', ['order_id' => $order, 'version' => PosOrder::findOrFail($order)->version, 'product_id' => $this->products[$code]->id, 'quantity' => $quantity])->assertOk();
        }

        return Sale::findOrFail($this->pos('confirm', ['order_id' => $order, 'version' => PosOrder::findOrFail($order)->version])->assertOk()->json('id'));
    }

    /** @return array<string, list<mixed>> rows of a table by the first column */
    private function rows(array $table): array
    {
        return collect($table['rows'])->keyBy(0)->all();
    }

    private function build(string $report): array
    {
        $today = CarbonImmutable::now('Africa/Maputo');

        return collect(app(Reports::class)->build($report, $this->establishment->id, $today, $today))->keyBy('key')->all();
    }

    public function test_margin_uses_lot_costs_and_never_shows_unknown_cost_as_zero(): void
    {
        $this->opening('I01', '10', '500');
        $this->opening('B01', '24', '25');
        $this->opening('B02', '10', '');
        $recipe = RecipeVersion::findOrFail($this->erp($this->stock, 'recipe-save', ['product_id' => $this->products['P02']->id, 'yield_quantity' => '1',
            'components' => [['product_id' => $this->products['I01']->id, 'quantity' => '0.2', 'basis' => 'gross', 'loss_percent' => '']]])->assertOk()->json('id'));
        $this->erp($this->stock, 'recipe-activate', ['recipe_id' => $recipe->id, 'version' => $recipe->fresh()->version])->assertOk();
        $this->erp($this->manager, 'stock-activate', ['current_password' => $this->password])->assertOk();

        $sale = $this->sale(['P02' => '2', 'B01' => '3', 'P04' => '1', 'B02' => '1']);
        $line = $sale->lines()->where('product_id', $this->products['B01']->id)->firstOrFail();
        $this->pos('adjust', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'kind' => 'return', 'line_id' => $line->id, 'quantity' => '1',
            'physical_state' => 'not_used'] + $this->approval('Cliente devolveu fechado'))->assertOk();

        $table = $this->build('vendas')['vendas.produtos'];
        $rows = $this->rows($table);
        // P02: 2 × 300 = 600,00; 0,4 kg × 500,00 = 200,00 of lot cost; margin 400,00 (66,7 %).
        $this->assertSame(['2', 60000, 0, 0, 60000, 20000, 'Definitivo', 40000, '66.7'], array_slice($rows['P02 · Hambúrguer'], 1));
        // B01: 3 sold, 1 returned; the cost is what left stock (3 × 25,00).
        $this->assertSame(['2', 18000, 0, 6000, 12000, 7500, 'Definitivo', 4500, '37.5'], array_slice($rows['B01 · Refrigerante'], 1));
        // TS-50: no recipe and no own stock — no cost, no margin; never 100 %.
        $this->assertSame([10000, null, 'Indisponível', null, null], array_slice($rows['P04 · Salada'], 5));
        // A lot without purchase price leaves at unknown cost: provisional, not definitive.
        $this->assertSame('Provisório', $rows['B02 · Água'][7]);

        $summary = collect($table['summary'])->keyBy('label');
        $this->assertSame(87000, $summary['Receita líquida']['value']);
        $this->assertSame('Confere com Finanças · resumo', $summary['Receita líquida']['note']);
        $today = CarbonImmutable::now('Africa/Maputo');
        $this->assertSame(87000, app(FinanceReport::class)->summary($this->establishment->id, $today, $today)['net_sales_cents']);
        $this->assertSame(44500, $summary['Margem com custo definitivo']['value']);
        $this->assertMatchesRegularExpression('/ · \d+,\d %$/', $summary['Margem com custo definitivo']['note']);
        $this->assertSame(15000, $summary['Receita sem custo definitivo']['value']);

        // Stock valuation: the lot without price is not valued at zero.
        $stock = $this->rows($this->build('stock')['stock.saldos']);
        $this->assertSame(['9.6', 480000, '0', '0', 'Definitivo'], array_slice($stock['I01 · Carne'], 3));
        $this->assertSame(['9', 0, '9', '0', 'Provisório'], array_slice($stock['B02 · Água'], 3));
        $this->signedIn($this->finance)->get(route('erp.reports', ['relatorio' => 'vendas']))->assertOk()
            ->assertSee('Vendas e margem por produto')->assertSee('Indisponível')->assertSee('Provisório')->assertSee('66,7 %');
    }

    public function test_reports_are_scoped_read_and_exported_with_filters_and_audit(): void
    {
        $this->opening('B01', '5', '25', now('Africa/Maputo')->addDays(3)->toDateString());
        $other = Establishment::create(['code' => 'OUT', 'name' => 'Outro restaurante']);
        $location = StockLocation::create(['establishment_id' => $other->id, 'code' => 'ARM', 'name' => 'Armazém alheio', 'kind' => 'warehouse']);
        $category = Category::create(['establishment_id' => $other->id, 'code' => 'CAT', 'name' => 'Alheia']);
        $foreign = Product::create(['establishment_id' => $other->id, 'category_id' => $category->id, 'code' => 'X01', 'name' => 'Produto alheio', 'base_unit' => 'un',
            'active' => true, 'pos_enabled' => false, 'version' => 1, 'stock_tracked' => true]);
        $lot = StockLot::create(['establishment_id' => $other->id, 'product_id' => $foreign->id, 'origin' => 'opening', 'unit_cost' => '1', 'received_at' => now(), 'created_by' => $this->user('manager', $other)->id]);
        StockBalance::create(['establishment_id' => $other->id, 'product_id' => $foreign->id, 'location_id' => $location->id, 'lot_id' => $lot->id, 'quantity' => '7', 'version' => 1]);

        $this->signedIn($this->cashier)->get(route('erp.reports'))->assertForbidden();
        $this->signedIn($this->stock)->post(route('erp.reports.export'), ['tabela' => 'stock.saldos'])->assertForbidden();
        $this->signedIn($this->finance)->get(route('erp.reports', ['relatorio' => 'stock', 'de' => '2026-01-01', 'ate' => '2027-12-31']))->assertSessionHasErrors('ate');
        $this->signedIn($this->finance)->get(route('erp.reports', ['de' => now('Africa/Maputo')->addDays(2)->toDateString()]))->assertSessionHasErrors('de');
        $this->signedIn($this->finance)->post(route('erp.reports.export'), ['tabela' => 'nada.disto'])->assertNotFound();

        $page = $this->signedIn($this->finance)->get(route('erp.reports', ['relatorio' => 'stock']))->assertOk();
        $page->assertSee('B01 · Refrigerante')->assertSee('Vence em 3 dias')->assertDontSee('Produto alheio');

        $from = now('Africa/Maputo')->startOfMonth()->toDateString();
        $to = now('Africa/Maputo')->toDateString();
        $response = $this->signedIn($this->finance)->post(route('erp.reports.export'), ['tabela' => 'stock.saldos', 'de' => $from, 'ate' => $to, 'establishment_id' => $other->id]);
        $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $response->streamedContent();
        $this->assertStringContainsString('Período;"'.$from.' a '.$to.' (dias inteiros, Africa/Maputo)"', $csv);
        $this->assertStringContainsString('"Gerado por";', $csv);
        $this->assertStringContainsString('"B01 · Refrigerante";Cozinha;un;5;125,00;0;0;Definitivo', $csv);
        $this->assertStringNotContainsString('alheio', $csv);
        $event = DB::table('audit_events')->where('action', 'report.exported')->sole();
        $this->assertSame($this->finance->id, $event->actor_id);
        $this->assertStringContainsString('tabela=stock.saldos&de='.$from, json_decode($event->context, true)['source']);

        // Text a spreadsheet would run as a formula is neutralised; negative numbers stay numbers.
        $balance = StockBalance::where('establishment_id', $this->establishment->id)->whereNotNull('lot_id')->sole();
        $this->erp($this->stock, 'adjust', ['kind' => 'waste', 'direction' => 'out', 'balance_id' => $balance->id, 'quantity' => '1'] + $this->approval('=SOMA(1;2) garrafa partida'))->assertOk();
        $losses = $this->signedIn($this->manager)->post(route('erp.reports.export'), ['tabela' => 'producao.perdas'])->assertOk()->streamedContent();
        $this->assertStringContainsString(";Desperdício;-1;un;-25,00;Definitivo;\"'=SOMA(1;2) garrafa partida\"", $losses);
        $this->assertStringContainsString('Desperdício;-25,00', $losses);
    }

    public function test_sales_without_a_stock_exit_keep_the_margin_provisional(): void
    {
        $this->opening('B01', '10', '25');
        // Sold before the stock cut-off: no exit and no cost for this unit.
        $this->sale(['B01' => '1']);
        $this->erp($this->manager, 'stock-activate', ['current_password' => $this->password])->assertOk();
        $this->sale(['B01' => '1']);

        $row = $this->rows($this->build('vendas')['vendas.produtos'])['B01 · Refrigerante'];
        // 2 sold for 120,00 but only one left stock (25,00): the margin is not definitive.
        $this->assertSame(['2', 12000, 0, 0, 12000, 2500, 'Provisório', 9500], array_slice($row, 1, 8));
        $summary = collect($this->build('vendas')['vendas.produtos']['summary'])->keyBy('label');
        $this->assertSame([0, 12000], [$summary['Margem com custo definitivo']['value'], $summary['Receita sem custo definitivo']['value']]);
    }

    public function test_receipts_report_matches_the_finance_summary_and_every_report_opens(): void
    {
        $account = ReceivingAccount::create(['establishment_id' => $this->establishment->id, 'code' => 'MP', 'method' => 'mpesa', 'name' => 'M-Pesa loja']);
        $sale = $this->sale(['P04' => '3']);
        $this->pos('payment', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'method' => 'cash', 'amount' => '100', 'tendered' => '100'])->assertOk();
        $this->pos('payment', ['sale_id' => $sale->id, 'version' => $sale->fresh()->version, 'method' => 'mpesa', 'amount' => '200', 'account_id' => $account->id,
            'external_reference' => 'MP123'])->assertOk();

        $table = $this->build('recebimentos')['recebimentos.meios'];
        $this->assertEqualsCanonicalizing([['Vendas', 'Dinheiro', '—', 10000, 0, 10000, 0], ['Vendas', 'M-Pesa', 'M-Pesa loja', 0, 0, 0, 20000]], $table['rows']);
        $summary = collect($table['summary'])->keyBy('label');
        $this->assertSame([10000, 'Confere com Finanças · resumo'], [$summary['Recebido das vendas (líquido)']['value'], $summary['Recebido das vendas (líquido)']['note']]);
        $this->assertSame(20000, $summary['Pendente (não recebido)']['value']);
        $this->assertSame('Aberta', $this->build('recebimentos')['recebimentos.caixa']['rows'][0][8]);

        foreach (array_keys(Reports::REPORTS) as $report) {
            $this->signedIn($this->manager)->get(route('erp.reports', ['relatorio' => $report]))->assertOk()->assertSee(Reports::REPORTS[$report]);
        }
    }

    public function test_home_figures_match_the_sales_report_by_maputo_day_and_need_the_reports_permission(): void
    {
        $this->sale(['P02' => '1']);
        $older = $this->sale(['P04' => '2']);
        $today = CarbonImmutable::now('Africa/Maputo')->startOfDay();
        // One minute before midnight in Maputo belongs to the day before, although it is 21:59 in UTC.
        Sale::whereKey($older->id)->update(['confirmed_at' => $today->subMinute()->utc()]);

        $figures = $this->signedIn($this->finance)->get('/')->assertOk()->assertSee('Vendas líquidas')->viewData('figures');
        $this->assertSame([20000, 30000], array_slice($figures['chart']['current'], -2));
        $this->assertSame(['P02 · Hambúrguer'], array_column($figures['sold'], 0));
        $this->assertSame([], $figures['margins']);
        $this->assertSame(50000, array_sum(array_column($figures['months'], 1)));
        $this->assertSame(30000, collect($this->build('vendas')['vendas.produtos']['summary'])->keyBy('label')['Receita líquida']['value']);

        $this->signedIn($this->cashier)->get('/')->assertOk()->assertDontSee('Vendas líquidas')->assertDontSee('300,00 MZN')->assertViewHas('figures', null);
    }

    public function test_the_catalogue_list_filters_by_text_category_state_and_unit(): void
    {
        $names = fn (array $filters) => $this->signedIn($this->stock)->get(route('pos.catalog', $filters))->assertOk()->viewData('products')->pluck('code')->sort()->values()->all();
        $this->products['P04']->update(['active' => false]);

        $this->assertSame(['B02'], $names(['q' => 'gua']));
        $this->assertSame(['P02', 'P04'], $names(['q' => 'P0']));
        $this->assertSame(['I01'], $names(['unit' => 'kg']));
        $this->assertSame(['B01', 'B02', 'P02'], $names(['state' => 'on']));
        $this->assertSame(['I01', 'P04'], $names(['state' => 'off']));
        $this->assertSame([], $names(['category' => 999999]));
        $this->getJson(route('pos.catalog', ['state' => 'outro']))->assertUnprocessable();
    }
}
