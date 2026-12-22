<?php

namespace App\Actions\Erp;

use App\Models\B2bOrder;
use App\Models\CustomerReceipt;
use App\Models\FinanceObligation;
use App\Models\Sale;
use App\Support\LocalDate;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Management reports (ERP-F, PR-18, RN-24). Each table states its formula, reference date and exclusions; money is
 * integer cents, quantities are decimal strings. A cost the system does not know is never shown as zero: margins are
 * marked provisional or unavailable (RN-15, TS-50). The period is [from 00:00, to + 1 day 00:00) in Africa/Maputo.
 *
 * @phpstan-type Column array{label: string, type: 'text'|'money'|'quantity'|'percent'|'datetime'|'date'}
 * @phpstan-type Table array{key: string, title: string, formula: string, reference: string, excludes: string, columns: list<Column>, rows: list<list<mixed>>, summary: list<array{label: string, value: int|string, note?: string}>}
 */
final class Reports
{
    public const ZONE = 'Africa/Maputo';

    public const REPORTS = [
        'vendas' => 'Vendas e margem',
        'recebimentos' => 'Recebimentos e caixa',
        'stock' => 'Stock e validade',
        'compras' => 'Compras',
        'producao' => 'Produção e perdas',
        'b2b' => 'Clientes B2B',
    ];

    public const COST_STATUS = ['known' => 'Definitivo', 'provisional' => 'Provisório', 'unavailable' => 'Indisponível'];

    private int $establishment;

    private CarbonImmutable $from;

    private CarbonImmutable $to;

    private Carbon $start;

    private Carbon $end;

    public function __construct(private FinanceReport $finance) {}

    /** @return list<Table> */
    public function build(string $report, int $establishment, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $this->establishment = $establishment;
        $this->from = $from;
        $this->to = $to;
        $this->start = Carbon::parse($from->toDateString(), self::ZONE)->startOfDay()->utc();
        $this->end = Carbon::parse($to->toDateString(), self::ZONE)->addDay()->startOfDay()->utc();

        $tables = match ($report) {
            'vendas' => [$this->salesByProduct(), $this->salesByDay()],
            'recebimentos' => [$this->receipts(), $this->cashSessions()],
            'stock' => [$this->stockValue(), $this->expiry()],
            'compras' => [$this->purchases()],
            'producao' => [$this->production(), $this->losses()],
            'b2b' => [$this->customers()],
        };

        return array_map(fn (array $table) => $this->normalise($table), $tables);
    }

    /** Quantities without trailing zeros («2.000000» → «2»), the same on screen and in the export. */
    private function normalise(array $table): array
    {
        foreach ($table['columns'] as $index => $column) {
            if ($column['type'] === 'quantity') {
                foreach ($table['rows'] as &$row) {
                    $row[$index] = $row[$index] === null ? null : (string) BigDecimal::of($row[$index])->strippedOfTrailingZeros();
                }
                unset($row);
            }
        }

        return $table;
    }

    /** One table of a report, for export. */
    public function table(string $key, int $establishment, CarbonImmutable $from, CarbonImmutable $to): ?array
    {
        $report = explode('.', $key)[0];
        if (! isset(self::REPORTS[$report])) {
            return null;
        }

        return collect($this->build($report, $establishment, $from, $to))->firstWhere('key', $key);
    }

    /** @return Table */
    private function salesByProduct(): array
    {
        $rows = [];
        $row = function (string $key, string $name) use (&$rows): string {
            $rows[$key] ??= ['name' => $name, 'quantity' => BigDecimal::zero(), 'gross' => 0, 'discount' => 0, 'adjusted' => 0, 'net' => 0,
                'cost' => 0, 'has_cost' => false, 'provisional' => false, 'covered' => BigDecimal::zero(), 'product' => ! str_starts_with($key, 'fee:')];

            return $key;
        };
        $lines = DB::table('sale_lines')->join('sales', 'sales.id', '=', 'sale_lines.sale_id')->leftJoin('products', 'products.id', '=', 'sale_lines.product_id')
            ->where('sales.establishment_id', $this->establishment)->where('sales.confirmed_at', '>=', $this->start)->where('sales.confirmed_at', '<', $this->end)
            ->get(['sale_lines.product_id', 'sale_lines.name', 'sale_lines.quantity', 'sale_lines.gross_cents', 'sale_lines.discount_cents', 'sale_lines.total_cents', 'products.code', 'products.name as product_name']);
        foreach ($lines as $line) {
            $key = $row($this->productKey($line->product_id, $line->name), $this->productName($line));
            $rows[$key]['quantity'] = $rows[$key]['quantity']->plus($line->quantity);
            $rows[$key]['gross'] += (int) $line->gross_cents;
            $rows[$key]['discount'] += (int) $line->discount_cents;
            $rows[$key]['net'] += (int) $line->total_cents;
        }
        $adjustments = DB::table('sale_adjustment_lines')->join('sale_adjustments', 'sale_adjustments.id', '=', 'sale_adjustment_lines.adjustment_id')
            ->join('sale_lines', 'sale_lines.id', '=', 'sale_adjustment_lines.sale_line_id')->leftJoin('products', 'products.id', '=', 'sale_lines.product_id')
            ->where('sale_adjustments.establishment_id', $this->establishment)->where('sale_adjustments.created_at', '>=', $this->start)->where('sale_adjustments.created_at', '<', $this->end)
            ->get(['sale_lines.product_id', 'sale_lines.name', 'sale_adjustment_lines.quantity', 'sale_adjustment_lines.amount_cents', 'products.code', 'products.name as product_name']);
        foreach ($adjustments as $line) {
            $key = $row($this->productKey($line->product_id, $line->name), $this->productName($line));
            $rows[$key]['quantity'] = $rows[$key]['quantity']->minus($line->quantity);
            $rows[$key]['adjusted'] += (int) $line->amount_cents;
            $rows[$key]['net'] -= (int) $line->amount_cents;
        }
        foreach ($this->costOfSales() as $productId => $cost) {
            $product = DB::table('products')->where('id', $productId)->first(['code', 'name']);
            $key = $row($this->productKey($productId, ''), $product->code.' · '.$product->name);
            $rows[$key]['cost'] += $cost['cents'];
            $rows[$key]['has_cost'] = true;
            $rows[$key]['provisional'] = $rows[$key]['provisional'] || $cost['provisional'];
            $rows[$key]['covered'] = $cost['covered'];
        }

        uasort($rows, fn ($a, $b) => [$b['net'], $a['name']] <=> [$a['net'], $b['name']]);
        $table = [];
        $totals = ['net' => 0, 'known_net' => 0, 'known_cost' => 0, 'uncertain_net' => 0, 'provisional_cost' => 0];
        foreach ($rows as $entry) {
            $uncovered = $entry['has_cost'] && $entry['quantity']->isGreaterThan($entry['covered']);
            $status = ! $entry['has_cost'] ? 'unavailable' : ($entry['provisional'] || $uncovered ? 'provisional' : 'known');
            $margin = $status === 'unavailable' ? null : $entry['net'] - $entry['cost'];
            $table[] = [$entry['name'], (string) $entry['quantity'], $entry['gross'], $entry['discount'], $entry['adjusted'], $entry['net'],
                $entry['has_cost'] ? $entry['cost'] : null, $entry['product'] ? self::COST_STATUS[$status] : 'Taxa (sem custo de stock)', $margin, $this->percent($margin, $entry['net'])];
            $totals['net'] += $entry['net'];
            if ($status === 'known') {
                $totals['known_net'] += $entry['net'];
                $totals['known_cost'] += $entry['cost'];
            } else {
                $totals['uncertain_net'] += $entry['net'];
                $totals['provisional_cost'] += $status === 'provisional' ? $entry['cost'] : 0;
            }
        }
        $finance = $this->finance->summary($this->establishment, $this->from, $this->to)['net_sales_cents'];
        $knownMargin = $totals['known_net'] - $totals['known_cost'];

        return [
            'key' => 'vendas.produtos', 'title' => 'Vendas e margem por produto',
            'formula' => 'Receita líquida = valor das linhas vendidas (já com descontos) − devoluções/cancelamentos. Custo = custo dos lotes que saíram do stock por operações do produto (ingredientes na preparação, produto em stock na entrega) − devoluções ao stock. Margem = receita líquida − custo.',
            'reference' => 'Receita: data de confirmação da venda. Correções: data da correção. Custo: data da saída do stock (uma mesa aberta antes da meia-noite pode ter o custo num dia e a venda no outro).',
            'excludes' => 'Sinais e recebimentos não são receita. Custo «Provisório»: há saídas sem custo conhecido (falta autorizada ou lote sem preço), ou parte da quantidade vendida não teve saída de stock no período (venda antes da ativação do stock ou da receita, preparação noutro dia); o custo mostrado está incompleto. Custo «Indisponível»: o produto não tem receita nem stock próprio, ou o stock automático não estava ativo — sem margem. A produção para stock entra no custo quando o produto sai na entrega. Itens cancelados depois de usados ficam no custo do produto.',
            'columns' => [['label' => 'Produto', 'type' => 'text'], ['label' => 'Quantidade líquida', 'type' => 'quantity'], ['label' => 'Bruto', 'type' => 'money'],
                ['label' => 'Descontos', 'type' => 'money'], ['label' => 'Devoluções/cancelamentos', 'type' => 'money'], ['label' => 'Receita líquida', 'type' => 'money'],
                ['label' => 'Custo', 'type' => 'money'], ['label' => 'Estado do custo', 'type' => 'text'], ['label' => 'Margem', 'type' => 'money'], ['label' => 'Margem %', 'type' => 'percent']],
            'rows' => array_values($table),
            'summary' => [
                ['label' => 'Receita líquida', 'value' => $totals['net'], 'note' => $finance === $totals['net'] ? 'Confere com Finanças · resumo' : 'Diferente de Finanças · resumo ('.Money::display($finance).')'],
                ['label' => 'Margem com custo definitivo', 'value' => $knownMargin, 'note' => 'Receita '.Money::display($totals['known_net']).' − custo '.Money::display($totals['known_cost']).($totals['known_net'] > 0 ? ' · '.str_replace('.', ',', (string) $this->percent($knownMargin, $totals['known_net'])).' %' : '')],
                ['label' => 'Receita sem custo definitivo', 'value' => $totals['uncertain_net'], 'note' => 'Não entra na margem; custo provisório conhecido '.Money::display($totals['provisional_cost'])],
            ],
        ];
    }

    /**
     * Net cost of stock exits caused by sales operations in the period, by the product sold (PR-08). Production batches
     * are left out: their cost moves into the produced lot and counts when that product leaves.
     *
     * «covered» is the quantity of the product sold whose exit was registered (the basis of each source once, less the
     * share returned to stock): when it is below the quantity sold, part of the sales has no cost and the margin cannot
     * be definitive (sales before the stock cut-off or before the recipe was active).
     *
     * @return array<int, array{cents: int, provisional: bool, covered: BigDecimal}>
     */
    private function costOfSales(): array
    {
        $issues = fn () => DB::table('stock_issues as si')
            ->leftJoin('pos_order_lines as pol', fn ($j) => $j->on('pol.id', '=', 'si.source_id')->where('si.source_type', 'pos_order_line'))
            ->leftJoin('service_items as svi', fn ($j) => $j->on('svi.id', '=', 'si.source_id')->where('si.source_type', 'service_item'))
            ->leftJoin('kitchen_ticket_lines as ktl', fn ($j) => $j->on('ktl.id', '=', 'si.source_id')->where('si.source_type', 'kitchen_line'))
            ->leftJoin('service_items as ksi', 'ksi.id', '=', 'ktl.service_item_id')
            ->leftJoin('sale_lines as sl', fn ($j) => $j->on('sl.id', '=', 'si.source_id')->where('si.source_type', 'sale_line'))
            ->where('si.establishment_id', $this->establishment)->where('si.source_type', '<>', 'production_batch')
            ->selectRaw('si.id, si.source_type, si.source_id, si.basis_quantity, si.quantity, si.reversed_quantity, si.cost_cents, si.provisional, COALESCE(pol.product_id, svi.product_id, ksi.product_id, sl.product_id) AS sold_product_id')
            ->selectRaw("EXISTS (SELECT 1 FROM stock_movements m WHERE m.source_type = 'stock_issue' AND m.source_id = si.id AND m.unit_cost IS NULL AND m.kind <> 'reversal') AS unknown_cost");

        $costs = [];
        $sources = [];
        foreach ($issues()->where('si.created_at', '>=', $this->start)->where('si.created_at', '<', $this->end)->get() as $issue) {
            $costs[$issue->sold_product_id] ??= ['cents' => 0, 'provisional' => false, 'covered' => BigDecimal::zero()];
            $costs[$issue->sold_product_id]['cents'] += (int) $issue->cost_cents;
            $costs[$issue->sold_product_id]['provisional'] = $costs[$issue->sold_product_id]['provisional'] || $issue->provisional || $issue->unknown_cost;
            if (! isset($sources[$issue->source_type.':'.$issue->source_id])) {
                $sources[$issue->source_type.':'.$issue->source_id] = true;
                $kept = BigDecimal::of($issue->quantity)->minus($issue->reversed_quantity);
                $costs[$issue->sold_product_id]['covered'] = $costs[$issue->sold_product_id]['covered']
                    ->plus(BigDecimal::of($issue->basis_quantity)->multipliedBy($kept)->dividedBy($issue->quantity, 6, RoundingMode::Down));
            }
        }
        $reversals = DB::table('stock_movements')->where('establishment_id', $this->establishment)->where('kind', 'reversal')->where('source_type', 'stock_issue')
            ->where('created_at', '>=', $this->start)->where('created_at', '<', $this->end)->get(['source_id', 'quantity', 'unit_cost']);
        if ($reversals->isNotEmpty()) {
            $sold = $issues()->whereIn('si.id', $reversals->pluck('source_id')->unique())->pluck('sold_product_id', 'si.id');
            foreach ($reversals as $movement) {
                $product = $sold[$movement->source_id] ?? null;
                if ($product === null) {
                    continue;
                }
                $costs[$product] ??= ['cents' => 0, 'provisional' => false, 'covered' => BigDecimal::zero()];
                if ($movement->unit_cost === null) {
                    $costs[$product]['provisional'] = true;
                } else {
                    $costs[$product]['cents'] -= Money::line((string) BigDecimal::of($movement->quantity)->abs()->toScale(6), $movement->unit_cost);
                }
            }
        }

        return $costs;
    }

    /** @return Table */
    private function salesByDay(): array
    {
        $days = [];
        foreach ($this->period() as $day) {
            $days[$day] = ['count' => 0, 'total' => 0, 'adjusted' => 0];
        }
        $sales = Sale::where('establishment_id', $this->establishment)->where('confirmed_at', '>=', $this->start)->where('confirmed_at', '<', $this->end)->get(['confirmed_at', 'total_cents', 'discount_cents']);
        foreach ($sales as $sale) {
            $day = $sale->confirmed_at->copy()->timezone(self::ZONE)->toDateString();
            $days[$day]['count']++;
            $days[$day]['total'] += $sale->total_cents;
        }
        foreach (DB::table('sale_adjustments')->where('establishment_id', $this->establishment)->where('created_at', '>=', $this->start)->where('created_at', '<', $this->end)->get(['created_at', 'amount_cents']) as $adjustment) {
            $days[Carbon::parse($adjustment->created_at, 'UTC')->timezone(self::ZONE)->toDateString()]['adjusted'] += (int) $adjustment->amount_cents;
        }
        $rows = [];
        foreach (array_filter($days, fn ($values) => $values['count'] > 0 || $values['adjusted'] > 0) as $day => $values) {
            $rows[] = [$day, $values['count'], $values['total'], $values['adjusted'], $values['total'] - $values['adjusted'], $values['count'] > 0 ? intdiv($values['total'], $values['count']) : null];
        }

        return [
            'key' => 'vendas.dias', 'title' => 'Vendas por dia',
            'formula' => 'Vendas = total das vendas confirmadas no dia (já com descontos); líquido = vendas − correções do dia; valor médio = vendas ÷ número de vendas (arredondado ao centavo inferior).',
            'reference' => 'Dia de Maputo da confirmação da venda e da correção.',
            'excludes' => 'Pedidos não confirmados, contas abertas e sinais não contam. Dias sem vendas nem correções não aparecem.',
            'columns' => [['label' => 'Dia', 'type' => 'date'], ['label' => 'N.º de vendas', 'type' => 'text'], ['label' => 'Vendas', 'type' => 'money'],
                ['label' => 'Correções', 'type' => 'money'], ['label' => 'Líquido', 'type' => 'money'], ['label' => 'Valor médio', 'type' => 'money']],
            'rows' => $rows,
            'summary' => [['label' => 'Vendas confirmadas', 'value' => (int) collect($rows)->sum(2)], ['label' => 'Número de vendas', 'value' => (string) count($sales)]],
        ];
    }

    /** @return Table */
    private function receipts(): array
    {
        $accounts = DB::table('receiving_accounts')->where('establishment_id', $this->establishment)->pluck('name', 'id');
        $rows = [];
        $add = function (string $origin, string $method, ?int $account, string $field, int $cents) use (&$rows, $accounts) {
            $key = $origin.'|'.$method.'|'.$account;
            $rows[$key] ??= ['origin' => $origin, 'method' => $method, 'account' => $account ? ($accounts[$account] ?? '—') : '—', 'confirmed' => 0, 'refunded' => 0, 'pending' => 0];
            $rows[$key][$field] += $cents;
        };
        $between = fn ($query, string $column) => $query->where('establishment_id', $this->establishment)->where($column, '>=', $this->start)->where($column, '<', $this->end);
        foreach ($between(DB::table('payment_attempts')->where('state', 'confirmed'), 'verified_at')->get() as $payment) {
            $add('Vendas', $payment->method, $payment->receiving_account_id, 'confirmed', (int) $payment->amount_cents);
        }
        foreach ($between(DB::table('payment_refunds')->where('state', 'confirmed')->where('allocated', true), 'confirmed_at')->get() as $refund) {
            $add('Vendas', $refund->method, $refund->receiving_account_id, 'refunded', (int) $refund->amount_cents);
        }
        foreach ($between(DB::table('payment_attempts')->where('state', 'pending'), 'created_at')->get() as $payment) {
            $add('Vendas', $payment->method, $payment->receiving_account_id, 'pending', (int) $payment->amount_cents);
        }
        foreach ($between(DB::table('customer_receipts')->where('state', 'confirmed'), 'verified_at')->get() as $receipt) {
            $add('Sinais B2B', $receipt->method, $receipt->receiving_account_id, 'confirmed', (int) $receipt->amount_cents);
        }
        foreach ($between(DB::table('customer_refunds'), 'created_at')->get() as $refund) {
            $add('Sinais B2B', $refund->method, $refund->receiving_account_id, 'refunded', (int) $refund->amount_cents);
        }
        foreach ($between(DB::table('customer_receipts')->where('state', 'pending'), 'created_at')->get() as $receipt) {
            $add('Sinais B2B', $receipt->method, $receipt->receiving_account_id, 'pending', (int) $receipt->amount_cents);
        }
        ksort($rows);
        $methods = ['cash' => 'Dinheiro', 'mpesa' => 'M-Pesa', 'emola' => 'e-Mola', 'card' => 'Cartão'];
        $table = array_map(fn ($r) => [$r['origin'], $methods[$r['method']] ?? $r['method'], $r['account'], $r['confirmed'], $r['refunded'], $r['confirmed'] - $r['refunded'], $r['pending']], array_values($rows));
        $sales = collect($table)->where(0, 'Vendas');
        $finance = $this->finance->summary($this->establishment, $this->from, $this->to)['net_received_cents'];
        $net = (int) $sales->sum(5);

        return [
            'key' => 'recebimentos.meios', 'title' => 'Recebimentos por meio e conta',
            'formula' => 'Líquido = confirmado − reembolsado (vendas) ou devolvido (sinais). Pendente = digitais registados no período e ainda por confirmar.',
            'reference' => 'Confirmado: data da confirmação (dinheiro na hora, digitais quando o operador confirma). Reembolsos e devoluções: data da confirmação. Pendente: data do registo.',
            'excludes' => 'Pendentes e divergentes não são recebidos. Sinais são crédito do cliente, não vendas. Reembolsos ainda não confirmados não contam.',
            'columns' => [['label' => 'Origem', 'type' => 'text'], ['label' => 'Meio', 'type' => 'text'], ['label' => 'Conta recebedora', 'type' => 'text'],
                ['label' => 'Confirmado', 'type' => 'money'], ['label' => 'Reembolsado/devolvido', 'type' => 'money'], ['label' => 'Líquido', 'type' => 'money'], ['label' => 'Pendente', 'type' => 'money']],
            'rows' => $table,
            'summary' => [
                ['label' => 'Recebido das vendas (líquido)', 'value' => $net, 'note' => $finance === $net ? 'Confere com Finanças · resumo' : 'Diferente de Finanças · resumo ('.Money::display($finance).')'],
                ['label' => 'Sinais recebidos (líquido)', 'value' => (int) collect($table)->where(0, 'Sinais B2B')->sum(5)],
                ['label' => 'Pendente (não recebido)', 'value' => (int) collect($table)->sum(6)],
            ],
        ];
    }

    /** @return Table */
    private function cashSessions(): array
    {
        $sessions = DB::table('cash_sessions')->join('devices', 'devices.id', '=', 'cash_sessions.device_id')->join('users', 'users.id', '=', 'cash_sessions.operator_id')
            ->where('cash_sessions.establishment_id', $this->establishment)
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('cash_sessions.closed_at', '>=', $this->start)->where('cash_sessions.closed_at', '<', $this->end))
                ->orWhere(fn ($q) => $q->whereNull('cash_sessions.closed_at')->where('cash_sessions.opened_at', '<', $this->end)))
            ->orderBy('cash_sessions.opened_at')->get(['cash_sessions.*', 'devices.name as device', 'users.name as operator']);
        $states = ['open' => 'Aberta', 'counting' => 'Em contagem', 'closed' => 'Fechada'];
        $rows = $sessions->map(fn ($s) => ['#'.$s->id.' · '.$s->device, $s->operator, $this->local($s->opened_at), $s->closed_at ? $this->local($s->closed_at) : null,
            (int) $s->opening_cents, $s->expected_cents === null ? null : (int) $s->expected_cents, $s->counted_cents === null ? null : (int) $s->counted_cents,
            $s->difference_cents === null ? null : (int) $s->difference_cents, $states[$s->state]])->all();

        return [
            'key' => 'recebimentos.caixa', 'title' => 'Sessões de caixa',
            'formula' => 'Esperado = abertura + dinheiro recebido + reforços − sangrias − reembolsos e pagamentos em dinheiro; diferença = contado − esperado (valores do fecho).',
            'reference' => 'Sessões fechadas no período e sessões ainda abertas.',
            'excludes' => 'Digitais não entram no dinheiro esperado. Sessões ainda abertas não têm contagem.',
            'columns' => [['label' => 'Caixa', 'type' => 'text'], ['label' => 'Operador', 'type' => 'text'], ['label' => 'Aberta', 'type' => 'datetime'], ['label' => 'Fechada', 'type' => 'datetime'],
                ['label' => 'Abertura', 'type' => 'money'], ['label' => 'Esperado', 'type' => 'money'], ['label' => 'Contado', 'type' => 'money'], ['label' => 'Diferença', 'type' => 'money'], ['label' => 'Estado', 'type' => 'text']],
            'rows' => $rows,
            'summary' => [['label' => 'Diferenças de caixa (soma)', 'value' => (int) collect($rows)->sum(7), 'note' => 'Negativo: faltou dinheiro'], ['label' => 'Sessões', 'value' => (string) count($rows)]],
        ];
    }

    /** @return Table */
    private function stockValue(): array
    {
        $balances = DB::table('stock_balances as b')->join('products as p', 'p.id', '=', 'b.product_id')->join('stock_locations as l', 'l.id', '=', 'b.location_id')
            ->leftJoin('stock_lots as lot', 'lot.id', '=', 'b.lot_id')->where('b.establishment_id', $this->establishment)->where('b.quantity', '<>', 0)
            ->orderBy('p.name')->orderBy('l.name')->get(['b.product_id', 'b.location_id', 'b.lot_id', 'b.quantity', 'lot.unit_cost', 'p.code', 'p.name', 'p.base_unit', 'l.name as location']);
        $rows = [];
        foreach ($balances as $balance) {
            $key = $balance->product_id.'@'.$balance->location_id;
            $rows[$key] ??= ['name' => $balance->code.' · '.$balance->name, 'unit' => $balance->base_unit, 'location' => $balance->location, 'quantity' => BigDecimal::zero(),
                'value' => 0, 'uncosted' => BigDecimal::zero(), 'shortage' => BigDecimal::zero()];
            if ($balance->lot_id === null) {
                $rows[$key]['shortage'] = $rows[$key]['shortage']->plus($balance->quantity);

                continue;
            }
            $rows[$key]['quantity'] = $rows[$key]['quantity']->plus($balance->quantity);
            if ($balance->unit_cost === null) {
                $rows[$key]['uncosted'] = $rows[$key]['uncosted']->plus($balance->quantity);
            } else {
                $rows[$key]['value'] += Money::line((string) BigDecimal::of($balance->quantity)->toScale(6), $balance->unit_cost);
            }
        }
        $table = array_map(fn ($r) => [$r['name'], $r['location'], $r['unit'], (string) $r['quantity'], $r['value'], (string) $r['uncosted'], (string) $r['shortage'],
            $r['uncosted']->isPositive() || $r['shortage']->isNegative() ? self::COST_STATUS['provisional'] : self::COST_STATUS['known']], array_values($rows));

        return [
            'key' => 'stock.saldos', 'title' => 'Stock valorizado (agora)',
            'formula' => 'Valor = Σ quantidade de cada lote × preço de compra desse lote (PR-08). Quantidade sem custo = lotes sem preço conhecido (não valorizados). Falta = saídas autorizadas sem stock, ainda por regularizar.',
            'reference' => 'Posição no momento da consulta; o período não se aplica.',
            'excludes' => 'Lotes sem preço não contam como valor zero: o estado fica «Provisório». Faltas não reduzem o valor dos lotes.',
            'columns' => [['label' => 'Produto', 'type' => 'text'], ['label' => 'Local', 'type' => 'text'], ['label' => 'Unidade', 'type' => 'text'], ['label' => 'Quantidade em lotes', 'type' => 'quantity'],
                ['label' => 'Valor conhecido', 'type' => 'money'], ['label' => 'Quantidade sem custo', 'type' => 'quantity'], ['label' => 'Falta registada', 'type' => 'quantity'], ['label' => 'Estado do custo', 'type' => 'text']],
            'rows' => $table,
            'summary' => [['label' => 'Valor conhecido do stock', 'value' => (int) collect($table)->sum(4)],
                ['label' => 'Linhas com custo provisório', 'value' => (string) collect($table)->where(7, self::COST_STATUS['provisional'])->count(), 'note' => 'Lotes sem preço ou faltas por regularizar']],
        ];
    }

    /** @return Table */
    private function expiry(): array
    {
        $today = LocalDate::today();
        $limit = LocalDate::addDays(7);
        $lots = DB::table('stock_balances as b')->join('stock_lots as lot', 'lot.id', '=', 'b.lot_id')->join('products as p', 'p.id', '=', 'b.product_id')
            ->join('stock_locations as l', 'l.id', '=', 'b.location_id')->where('b.establishment_id', $this->establishment)->where('b.quantity', '>', 0)
            ->whereNotNull('lot.expires_at')->where('lot.expires_at', '<=', $limit)->orderBy('lot.expires_at')->orderBy('p.name')
            ->get(['b.quantity', 'lot.id', 'lot.lot_code', 'lot.expires_at', 'lot.unit_cost', 'p.code', 'p.name', 'p.base_unit', 'l.name as location']);
        $rows = $lots->map(function ($lot) use ($today) {
            $expires = substr((string) $lot->expires_at, 0, 10);
            $days = (int) CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($expires), false);

            return [$lot->code.' · '.$lot->name, $lot->location, $lot->lot_code ?: 'Lote '.$lot->id, $expires, (string) BigDecimal::of($lot->quantity), $lot->base_unit,
                $lot->unit_cost === null ? null : Money::line((string) BigDecimal::of($lot->quantity)->toScale(6), $lot->unit_cost),
                $days < 0 ? 'Vencido (bloqueado)' : ($days === 0 ? 'Vence hoje' : 'Vence em '.$days.' dia'.($days > 1 ? 's' : ''))];
        })->all();

        return [
            'key' => 'stock.validade', 'title' => 'Lotes vencidos ou a vencer em 7 dias',
            'formula' => 'Lotes com saldo e validade até hoje + 7 dias; valor = quantidade × preço de compra do lote.',
            'reference' => 'Hoje em Maputo ('.$today.'); posição no momento da consulta.',
            'excludes' => 'Lotes sem validade. Lotes vencidos já não são usados nas saídas (RN-12) e devem ser registados como desperdício.',
            'columns' => [['label' => 'Produto', 'type' => 'text'], ['label' => 'Local', 'type' => 'text'], ['label' => 'Lote', 'type' => 'text'], ['label' => 'Validade', 'type' => 'date'],
                ['label' => 'Quantidade', 'type' => 'quantity'], ['label' => 'Unidade', 'type' => 'text'], ['label' => 'Valor', 'type' => 'money'], ['label' => 'Situação', 'type' => 'text']],
            'rows' => $rows,
            'summary' => [['label' => 'Valor em lotes vencidos', 'value' => (int) collect($rows)->filter(fn ($r) => str_starts_with($r[7], 'Vencido'))->sum(6)],
                ['label' => 'Valor a vencer em 7 dias', 'value' => (int) collect($rows)->reject(fn ($r) => str_starts_with($r[7], 'Vencido'))->sum(6)]],
        ];
    }

    /** @return Table */
    private function purchases(): array
    {
        $orders = DB::table('purchase_orders as o')->join('suppliers as s', 's.id', '=', 'o.supplier_id')->where('o.establishment_id', $this->establishment)->where('o.state', 'received')
            ->where('o.received_at', '>=', $this->start)->where('o.received_at', '<', $this->end)->orderBy('o.received_at')->get(['o.id', 'o.received_at', 'o.total_cents', 's.code', 's.name']);
        $obligations = FinanceObligation::where('establishment_id', $this->establishment)->whereIn('purchase_order_id', $orders->pluck('id'))->get()->keyBy('purchase_order_id');
        $states = ['requested' => 'Por aprovar', 'approved' => 'Por pagar', 'paid' => 'Paga', 'rejected' => 'Rejeitada', 'cancelled' => 'Cancelada'];
        $rows = $orders->map(function ($order) use ($obligations, $states) {
            $obligation = $obligations->get($order->id);

            return ['C-'.$order->id, $order->code.' · '.$order->name, $this->local($order->received_at), (int) $order->total_cents,
                $obligation ? $states[$obligation->state] : 'Fatura por registar', $obligation ? (int) $obligation->paid_cents : 0,
                $obligation ? (in_array($obligation->state, ['cancelled', 'rejected'], true) ? 0 : $obligation->balance()) : (int) $order->total_cents];
        })->all();
        $open = DB::table('purchase_orders')->where('establishment_id', $this->establishment)->whereIn('state', ['submitted', 'approved']);

        return [
            'key' => 'compras.recebidas', 'title' => 'Compras recebidas',
            'formula' => 'Total = Σ quantidade × preço de compra das linhas recebidas. Pago e saldo vêm da conta a pagar da compra.',
            'reference' => 'Data da receção (confirmada) da compra; pago e saldo: agora.',
            'excludes' => 'Compras por receber, canceladas e receções com divergência por resolver.',
            'columns' => [['label' => 'Compra', 'type' => 'text'], ['label' => 'Fornecedor', 'type' => 'text'], ['label' => 'Recebida', 'type' => 'datetime'], ['label' => 'Total', 'type' => 'money'],
                ['label' => 'Conta a pagar', 'type' => 'text'], ['label' => 'Pago', 'type' => 'money'], ['label' => 'Saldo', 'type' => 'money']],
            'rows' => $rows,
            'summary' => [['label' => 'Compras recebidas no período', 'value' => (int) collect($rows)->sum(3)],
                ['label' => 'Encomendado e por receber (agora)', 'value' => (int) (clone $open)->sum('total_cents'), 'note' => (clone $open)->count().' compra(s) submetida(s) ou aprovada(s)']],
        ];
    }

    /** @return Table */
    private function production(): array
    {
        $batches = DB::table('production_batches as b')->join('production_orders as o', 'o.id', '=', 'b.production_order_id')->join('products as p', 'p.id', '=', 'o.product_id')
            ->where('b.establishment_id', $this->establishment)->where('b.state', 'completed')->where('b.completed_at', '>=', $this->start)->where('b.completed_at', '<', $this->end)
            ->orderBy('b.completed_at')->get(['b.*', 'o.id as order_id', 'p.code', 'p.name', 'p.base_unit']);
        $rows = $batches->map(fn ($b) => ['OP-'.$b->order_id.' · parcela '.$b->sequence, $b->code.' · '.$b->name, $this->local($b->completed_at), (string) BigDecimal::of($b->quantity),
            (string) BigDecimal::of($b->good_quantity), (string) BigDecimal::of($b->loss_quantity), $b->base_unit, (int) $b->cost_cents, $b->provisional ? self::COST_STATUS['provisional'] : self::COST_STATUS['known'],
            $b->loss_reason])->all();

        return [
            'key' => 'producao.parcelas', 'title' => 'Produção concluída',
            'formula' => 'Custo da parcela = custo dos ingredientes consumidos (lotes usados). Quantidade = boa + perda.',
            'reference' => 'Data de conclusão da parcela.',
            'excludes' => 'Parcelas em curso e ordens canceladas sem parcela concluída. «Provisório»: houve ingredientes sem custo conhecido.',
            'columns' => [['label' => 'Parcela', 'type' => 'text'], ['label' => 'Produto', 'type' => 'text'], ['label' => 'Concluída', 'type' => 'datetime'], ['label' => 'Quantidade', 'type' => 'quantity'],
                ['label' => 'Boa', 'type' => 'quantity'], ['label' => 'Perda', 'type' => 'quantity'], ['label' => 'Unidade', 'type' => 'text'], ['label' => 'Custo', 'type' => 'money'], ['label' => 'Estado do custo', 'type' => 'text'], ['label' => 'Motivo da perda', 'type' => 'text']],
            'rows' => $rows,
            'summary' => [['label' => 'Custo da produção concluída', 'value' => (int) collect($rows)->sum(7)], ['label' => 'Parcelas', 'value' => (string) count($rows)]],
        ];
    }

    /** @return Table */
    private function losses(): array
    {
        $kinds = ['waste' => 'Desperdício', 'adjustment' => 'Ajuste aprovado', 'count_adjustment' => 'Diferença de contagem'];
        $movements = DB::table('stock_movements as m')->join('products as p', 'p.id', '=', 'm.product_id')->join('stock_locations as l', 'l.id', '=', 'm.location_id')
            ->where('m.establishment_id', $this->establishment)->whereIn('m.kind', array_keys($kinds))->where('m.created_at', '>=', $this->start)->where('m.created_at', '<', $this->end)
            ->orderBy('m.created_at')->get(['m.*', 'p.code', 'p.name', 'p.base_unit', 'l.name as location']);
        $rows = $movements->map(function ($m) use ($kinds) {
            $value = $m->unit_cost === null ? null : Money::line((string) BigDecimal::of($m->quantity)->abs()->toScale(6), $m->unit_cost) * (BigDecimal::of($m->quantity)->isNegative() ? -1 : 1);

            return [$this->local($m->created_at), $m->code.' · '.$m->name, $m->location, $kinds[$m->kind], (string) BigDecimal::of($m->quantity), $m->base_unit, $value,
                $value === null ? self::COST_STATUS['unavailable'] : self::COST_STATUS['known'], $m->reason];
        })->all();
        $byKind = fn (string $kind) => (int) collect($rows)->where(3, $kinds[$kind])->sum(6);
        $loss = (int) DB::table('production_batches')->where('establishment_id', $this->establishment)->where('state', 'completed')
            ->where('completed_at', '>=', $this->start)->where('completed_at', '<', $this->end)->get(['cost_cents', 'quantity', 'loss_quantity'])
            ->sum(fn ($b) => BigDecimal::of($b->loss_quantity)->isZero() ? 0 : (int) (string) BigDecimal::of($b->cost_cents)->multipliedBy($b->loss_quantity)->dividedBy($b->quantity, 0, RoundingMode::HalfUp));

        return [
            'key' => 'producao.perdas', 'title' => 'Desperdício e ajustes de stock',
            'formula' => 'Valor = quantidade × preço de compra do lote, com sinal (saída negativa, entrada positiva).',
            'reference' => 'Data do movimento de stock.',
            'excludes' => 'Consumo, vendas, transferências e compras. Movimentos sem preço de lote ficam «Indisponível» e não somam.',
            'columns' => [['label' => 'Data', 'type' => 'datetime'], ['label' => 'Produto', 'type' => 'text'], ['label' => 'Local', 'type' => 'text'], ['label' => 'Tipo', 'type' => 'text'],
                ['label' => 'Quantidade', 'type' => 'quantity'], ['label' => 'Unidade', 'type' => 'text'], ['label' => 'Valor', 'type' => 'money'], ['label' => 'Estado do custo', 'type' => 'text'], ['label' => 'Motivo', 'type' => 'text']],
            'rows' => $rows,
            'summary' => [['label' => 'Desperdício', 'value' => $byKind('waste')], ['label' => 'Ajustes e contagens (líquido)', 'value' => $byKind('adjustment') + $byKind('count_adjustment')],
                ['label' => 'Perda na produção (estimada)', 'value' => $loss, 'note' => 'Custo da parcela × perda ÷ quantidade']],
        ];
    }

    /** @return Table */
    private function customers(): array
    {
        $customers = DB::table('customers')->where('establishment_id', $this->establishment)->orderBy('name')->get(['id', 'code', 'name'])->keyBy('id');
        $rows = [];
        $row = function (int $customer) use (&$rows, $customers): int {
            $rows[$customer] ??= ['name' => $customers[$customer]->code.' · '.$customers[$customer]->name, 'open' => 0, 'remaining' => 0, 'sales' => 0, 'deposit' => 0, 'credit' => 0, 'overdue' => 0];

            return $customer;
        };
        foreach (B2bOrder::where('establishment_id', $this->establishment)->whereIn('state', B2bOrder::OPEN_STATES)->with('lines')->get() as $order) {
            $rows[$row($order->customer_id)]['open']++;
            $rows[$order->customer_id]['remaining'] += $order->remainingCents();
        }
        foreach (Sale::where('establishment_id', $this->establishment)->whereNotNull('customer_id')->where('confirmed_at', '>=', $this->start)->where('confirmed_at', '<', $this->end)->get() as $sale) {
            $rows[$row($sale->customer_id)]['sales'] += $sale->netTotal();
        }
        foreach (CustomerReceipt::where('establishment_id', $this->establishment)->where('state', 'confirmed')->get() as $receipt) {
            if ($receipt->available() > 0) {
                $rows[$row($receipt->customer_id)]['deposit'] += $receipt->available();
            }
        }
        foreach (Sale::where('establishment_id', $this->establishment)->whereNotNull('credit_due_at')->get() as $sale) {
            if ($sale->balance() > 0) {
                $rows[$row($sale->customer_id)]['credit'] += $sale->balance();
                $rows[$sale->customer_id]['overdue'] += LocalDate::past($sale->credit_due_at) ? $sale->balance() : 0;
            }
        }
        uasort($rows, fn ($a, $b) => $a['name'] <=> $b['name']);
        $table = array_map(fn ($r) => [$r['name'], (string) $r['open'], $r['remaining'], $r['sales'], $r['deposit'], $r['credit'], $r['overdue']], array_values($rows));

        return [
            'key' => 'b2b.clientes', 'title' => 'Clientes B2B',
            'formula' => 'Por entregar = quantidades nem entregues nem canceladas × preço acordado. Vendas = vendas a clientes identificados, líquidas de correções. Crédito por usar = sinais confirmados − alocados − devolvidos. Crédito por receber = saldo das vendas a crédito.',
            'reference' => 'Vendas: data de confirmação no período. Encomendas, sinais e crédito: agora. Vencido: prazo anterior a hoje em Maputo.',
            'excludes' => 'Cotações não aceites. Sinais pendentes. O crédito por usar não é venda nem recebimento de venda.',
            'columns' => [['label' => 'Cliente', 'type' => 'text'], ['label' => 'Encomendas abertas', 'type' => 'text'], ['label' => 'Por entregar', 'type' => 'money'], ['label' => 'Vendas no período', 'type' => 'money'],
                ['label' => 'Crédito por usar (sinais)', 'type' => 'money'], ['label' => 'Crédito por receber', 'type' => 'money'], ['label' => 'Vencido', 'type' => 'money']],
            'rows' => $table,
            'summary' => [['label' => 'Por entregar (agora)', 'value' => (int) collect($table)->sum(2)], ['label' => 'Crédito por receber (agora)', 'value' => (int) collect($table)->sum(5)],
                ['label' => 'Vencido (agora)', 'value' => (int) collect($table)->sum(6)]],
        ];
    }

    private function productKey(?int $productId, string $name): string
    {
        return $productId === null ? 'fee:'.$name : 'p:'.$productId;
    }

    private function productName(object $line): string
    {
        return $line->product_id === null ? $line->name : $line->code.' · '.$line->product_name;
    }

    /** One decimal, half up; null when there is no margin or no revenue. */
    private function percent(?int $margin, int $net): ?string
    {
        if ($margin === null || $net <= 0) {
            return null;
        }

        return (string) BigDecimal::of($margin)->multipliedBy(100)->dividedBy($net, 1, RoundingMode::HalfUp);
    }

    private function local(mixed $timestamp): string
    {
        return Carbon::parse($timestamp, 'UTC')->timezone(self::ZONE)->format('Y-m-d H:i');
    }

    /** @return Collection<int, string> */
    private function period(): Collection
    {
        $days = collect();
        for ($day = $this->from; $day->lte($this->to); $day = $day->addDay()) {
            $days->push($day->toDateString());
        }

        return $days;
    }
}
