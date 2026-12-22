<?php

namespace App\Actions\Pos;

use App\Actions\Printing\PrintQueue;
use App\Models\Device;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\InvoiceSeries;
use App\Models\InvoiceSetting;
use App\Models\Product;
use App\Models\Sale;
use App\Models\TaxRate;
use App\Models\User;
use App\Support\Money;
use App\Support\PosTerminal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Invoices and credit notes (DEC-026). A sale gets its invoice by itself when it is settled or handed over on credit; the
 * cashier can also issue it before. Numbers have no gaps: they are taken under the restaurant's lock, in the transaction
 * that stores the document. Menu prices include IVA, so the taxable amount is worked out from the total of each rate.
 */
final class Invoices
{
    private const CUSTOMER = ['invoice_name', 'invoice_nuit', 'invoice_address'];

    public function __construct(private ExecuteCommand $commands, private ManagerApproval $approval, private PrintQueue $queue) {}

    /** Why a new invoice cannot be issued now, or null when it can. */
    public static function blocked(int $establishmentId): ?string
    {
        $settings = InvoiceSetting::where('establishment_id', $establishmentId)->first();
        $establishment = Establishment::findOrFail($establishmentId);

        return match (true) {
            ! $settings?->enabled => 'A faturação está desligada. O administrador liga-a em Admin → Faturação.',
            ! $establishment->legal_name || ! $establishment->address => 'Falta o nome legal ou a morada do restaurante em Admin → Faturação.',
            $settings->charges_vat && ! $settings->default_tax_rate_id => 'Falta a taxa normal do IVA em Admin → Faturação.',
            $establishment->live_at !== null && ! $settings->authorization => 'Falta a referência da autorização da Autoridade Tributária em Admin → Faturação.',
            self::clockBehind($establishment) => 'O relógio do servidor está atrasado em relação à última fatura. Acerte a data e a hora do computador.',
            default => null,
        };
    }

    /** Invoice of the sale still in force: credit notes have not cancelled all of it. */
    public static function current(int $saleId): ?Invoice
    {
        return Invoice::where('sale_id', $saleId)->where('kind', 'invoice')->with('credits')->latest('id')->get()
            ->first(fn (Invoice $invoice) => $invoice->outstanding() > 0);
    }

    /** Customer data for the invoice, kept on the sale until it is issued. Leaves the sale unsaved. */
    public function remember(Sale $sale, array $data): void
    {
        $given = array_intersect_key($data, array_flip(self::CUSTOMER));
        if ($given === []) {
            return;
        }
        $given = array_map(fn ($value) => is_string($value) ? trim($value) : $value, $given) + array_fill_keys(self::CUSTOMER, null);
        $given['invoice_nuit'] = is_string($given['invoice_nuit']) ? preg_replace('/\s+/', '', $given['invoice_nuit']) : $given['invoice_nuit'];
        $given = array_map(fn ($value) => $value === '' ? null : $value, $given);
        $sale->fill(Validator::make($given, [
            'invoice_name' => ['nullable', 'required_with:invoice_nuit,invoice_address', 'string', 'max:160'],
            'invoice_nuit' => ['nullable', 'regex:/^[0-9]{9}$/D'],
            'invoice_address' => ['nullable', 'string', 'max:300'],
        ], ['invoice_nuit.regex' => 'O NUIT tem 9 algarismos.', 'invoice_name.required_with' => 'Escreva o nome que sai na fatura.'],
            ['invoice_name' => 'nome na fatura', 'invoice_address' => 'morada na fatura'])->validate());
    }

    /** Automatic invoice: the sale has just been settled or handed over on credit, inside another command. */
    public function settle(User $actor, PosTerminal $terminal, int $command, Sale $sale): ?Invoice
    {
        $due = $sale->netTotal() > 0 && ($sale->balance() === 0 || $sale->credit_due_at !== null);

        return $due && self::current($sale->id) === null && self::blocked($sale->establishment_id) === null
            ? $this->invoice($actor, $terminal, $command, $sale) : null;
    }

    /** Invoice asked for by the cashier, before payment or when the automatic one could not be issued. */
    public function issue(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'sales.confirm', 'pos.invoice.issued', $data, function (int $command) use ($actor, $terminal, $data) {
            $sale = Sale::where('establishment_id', $actor->establishment_id)->findOrFail($data['sale_id'] ?? 0);
            ExecuteCommand::version($sale, $data);
            abort_if(self::current($sale->id) !== null, 409, 'Esta venda já tem fatura.');
            abort_if($sale->netTotal() <= 0, 409, 'Esta venda não tem valor por faturar.');
            abort_if(($problem = self::blocked($actor->establishment_id)) !== null, 409, $problem ?? '');
            $this->remember($sale, $data);
            $sale->version++;
            $sale->save();

            return $this->result($sale, $this->invoice($actor, $terminal, $command, $sale));
        });
    }

    /** Wrong customer data: a credit note cancels the invoice and a new one is issued, with manager approval. */
    public function replace(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'sales.confirm', 'pos.invoice.replaced', $data, function (int $command) use ($actor, $terminal, $data) {
            $sale = Sale::where('establishment_id', $actor->establishment_id)->findOrFail($data['sale_id'] ?? 0);
            ExecuteCommand::version($sale, $data);
            $invoice = self::current($sale->id);
            abort_unless($invoice, 409, 'Esta venda não tem fatura para corrigir.');
            abort_if(($problem = self::blocked($actor->establishment_id)) !== null, 409, $problem ?? '');
            $this->remember($sale, $data + array_fill_keys(self::CUSTOMER, null));
            abort_unless($sale->isDirty(self::CUSTOMER), 409, 'Os dados do cliente são iguais aos da fatura atual.');
            $this->approval->consume($actor, $command, 'invoice_replacement', ['sale_id' => $sale->id, 'version' => $sale->version,
                'invoice' => $invoice->reference, 'customer' => $sale->only(self::CUSTOMER)], $data, 'sales.reverse.approve');
            $note = $this->credit($actor, $terminal, $command, $invoice, $this->remaining($invoice), $data['reason'], null);
            $sale->version++;
            $sale->save();

            return $this->result($sale, $this->invoice($actor, $terminal, $command, $sale)) + ['credit_note' => $note->reference];
        });
    }

    /** Credit note for a return or cancellation of an invoiced sale, inside that command. */
    public function creditAdjustment(User $actor, PosTerminal $terminal, int $command, Sale $sale, int $adjustmentId, string $reason): ?Invoice
    {
        $invoice = self::current($sale->id);
        if (! $invoice) {
            return null;
        }
        $lines = DB::table('sale_adjustment_lines')->where('adjustment_id', $adjustmentId)->where('amount_cents', '>', 0)->get()->keyBy('sale_line_id')
            ->map(fn ($line) => ['quantity' => (string) $line->quantity, 'total_cents' => (int) $line->amount_cents])->all();

        return $lines === [] ? null : $this->credit($actor, $terminal, $command, $invoice, $lines, $reason, $adjustmentId);
    }

    private function invoice(User $actor, PosTerminal $terminal, int $command, Sale $sale): Invoice
    {
        $settings = InvoiceSetting::where('establishment_id', $sale->establishment_id)->with('defaultRate')->sole();
        $lines = $this->withTax($this->saleLines($sale, $settings));
        $received = $sale->payments()->where('state', 'confirmed')->orderBy('id')->get()->map(fn ($payment) => ['method' => $payment->method,
            'cents' => $payment->amount_cents - ($payment->refunded_cents ?? 0), 'reference' => $payment->external_reference,
            'tendered_cents' => $payment->tendered_cents, 'change_cents' => $payment->change_cents])->filter(fn (array $payment) => $payment['cents'] > 0)->values();
        $deposit = $sale->netPaid() - $received->sum('cents');
        if ($sale->b2b_order_id !== null && $deposit > 0) {
            $received->prepend(['method' => 'deposit', 'cents' => $deposit]);
        }

        return $this->store($actor, $terminal, $command, $sale->id, 'invoice', $lines, [
            'customer_name' => $sale->invoice_name, 'customer_nuit' => $sale->invoice_nuit, 'customer_address' => $sale->invoice_address,
            'payments' => $received->all(), 'paid_cents' => min($sale->netPaid(), $lines->sum('total_cents')),
            'due_on' => $sale->balance() > 0 ? $sale->credit_due_at : null,
        ]);
    }

    /** @param array<int, array{quantity: string, total_cents: int}> $credited By sale line. */
    private function credit(User $actor, PosTerminal $terminal, int $command, Invoice $invoice, array $credited, string $reason, ?int $adjustmentId): Invoice
    {
        $remaining = $this->remaining($invoice);
        $lines = $invoice->lines->whereIn('sale_line_id', array_keys($credited))->map(function (InvoiceLine $line) use ($credited, $remaining) {
            $total = $credited[$line->sale_line_id]['total_cents'];
            $left = $remaining[$line->sale_line_id];
            abort_if($total > $left['total_cents'], 409, 'A nota de crédito excede o valor faturado em '.$line->name.'.');
            // The last credit takes what is left, so all the notes of a line add up to its invoice.
            $net = $total === $left['total_cents'] ? $left['net_cents']
                : BigDecimal::of($total)->multipliedBy($line->net_cents)->dividedBy($line->total_cents, 0, RoundingMode::HalfUp)->toInt();
            $net = max($total - ($left['total_cents'] - $left['net_cents']), min($net, $left['net_cents']));

            $quantity = $credited[$line->sale_line_id]['quantity'];

            return ['credited_line_id' => $line->id, 'quantity' => $quantity,
                'discount_cents' => $line->discount_cents > 0 ? max(0, Money::line($quantity, $line->unit_price) - $total) : 0,
                'net_cents' => $net, 'tax_cents' => $total - $net, 'total_cents' => $total]
                + $line->only(['sale_line_id', 'name', 'unit', 'unit_price', 'tax_name', 'rate_bp', 'tax_note']);
        })->values();

        return $this->store($actor, $terminal, $command, $invoice->sale_id, 'credit_note', $lines, [
            'credited_invoice_id' => $invoice->id, 'sale_adjustment_id' => $adjustmentId, 'reason' => $reason, 'payments' => [], 'paid_cents' => 0,
        ] + $invoice->only(['customer_name', 'customer_nuit', 'customer_address']));
    }

    /** @return array<int, array{quantity: string, net_cents: int, total_cents: int}> What each sale line still has invoiced. */
    private function remaining(Invoice $invoice): array
    {
        $credits = InvoiceLine::whereIn('credited_line_id', $invoice->lines->modelKeys())->get()->groupBy('credited_line_id');

        return $invoice->lines->mapWithKeys(function (InvoiceLine $line) use ($credits) {
            $prior = $credits->get($line->id, collect());

            return [$line->sale_line_id => [
                'quantity' => (string) $prior->reduce(fn (BigDecimal $left, InvoiceLine $credit) => $left->minus($credit->quantity), BigDecimal::of($line->quantity)),
                'net_cents' => $line->net_cents - $prior->sum('net_cents'), 'total_cents' => $line->total_cents - $prior->sum('total_cents'),
            ]];
        })->filter(fn (array $left) => $left['total_cents'] > 0)->all();
    }

    /** Sale lines without what was already returned, each with its IVA rate. */
    private function saleLines(Sale $sale, InvoiceSetting $settings): Collection
    {
        $returned = DB::table('sale_adjustment_lines')->whereIn('sale_line_id', $sale->lines()->pluck('id'))
            ->selectRaw('sale_line_id, SUM(quantity) AS quantity, SUM(amount_cents) AS amount_cents')->groupBy('sale_line_id')->get()->keyBy('sale_line_id');
        $sold = $sale->lines()->orderBy('id')->get();
        $products = Product::whereIn('id', $sold->pluck('product_id'))->pluck('tax_rate_id', 'id');
        $rates = TaxRate::where('establishment_id', $sale->establishment_id)->get()->keyBy('id');

        return $sold->map(function ($line) use ($returned, $products, $rates, $settings) {
            $back = $returned->get($line->id);
            $quantity = (string) BigDecimal::of($line->quantity)->minus((string) ($back->quantity ?? '0'));
            $total = $line->total_cents - (int) ($back->amount_cents ?? 0);
            $rate = $settings->charges_vat ? $rates->get($products->get($line->product_id)) ?? $settings->defaultRate : null;

            return ['sale_line_id' => $line->id, 'name' => $line->name, 'unit' => $line->unit, 'quantity' => $quantity, 'unit_price' => $line->unit_price,
                'discount_cents' => $line->discount_cents > 0 ? max(0, $back ? Money::line($quantity, $line->unit_price) - $total : $line->discount_cents) : 0,
                'total_cents' => $total, 'tax_name' => $rate->name ?? 'Sem IVA', 'rate_bp' => $rate->rate_bp ?? 0, 'tax_note' => $rate ? $rate->note : $settings->vat_note];
        })->filter(fn (array $line) => $line['total_cents'] > 0)->values();
    }

    /** Taxable amount from the IVA-inclusive total of each rate, then shared by its lines so the sums stay exact. */
    private function withTax(Collection $lines): Collection
    {
        $taxed = [];
        foreach ($lines->groupBy('tax_name', true) as $group) {
            $net = BigDecimal::of($group->sum('total_cents'))->multipliedBy(10000)->dividedBy(10000 + $group->first()['rate_bp'], 0, RoundingMode::HalfUp)->toInt();
            $shares = Money::allocate($net, $group->map(fn (array $line) => $line['total_cents'])->all());
            foreach ($group as $key => $line) {
                $taxed[$key] = $line + ['net_cents' => $shares[$key], 'tax_cents' => $line['total_cents'] - $shares[$key]];
            }
        }
        ksort($taxed);

        return collect($taxed);
    }

    private function store(User $actor, PosTerminal $terminal, int $command, int $saleId, string $kind, Collection $lines, array $values): Invoice
    {
        $establishment = Establishment::findOrFail($actor->establishment_id);
        $settings = InvoiceSetting::where('establishment_id', $establishment->id)->sole();
        $live = $establishment->live_at !== null;
        abort_if(self::clockBehind($establishment), 409, 'O relógio do servidor está atrasado em relação ao último documento emitido. Acerte a data e a hora do computador.');
        $year = (int) now(config('restaurant.timezone'))->format('Y');
        $series = InvoiceSeries::firstOrCreate(['establishment_id' => $establishment->id, 'kind' => $kind, 'live' => $live, 'year' => $year]);
        $number = InvoiceSeries::lockForUpdate()->findOrFail($series->id)->last_number + 1;
        $series->update(['last_number' => $number, 'last_issued_at' => now()]);
        $taxes = $lines->groupBy('tax_name')->map(fn (Collection $group, string $name) => ['name' => $name, 'rate_bp' => $group->first()['rate_bp'],
            'note' => $group->first()['tax_note'], 'net_cents' => $group->sum('net_cents'), 'tax_cents' => $group->sum('tax_cents'), 'total_cents' => $group->sum('total_cents')])->values();
        $invoice = Invoice::create($values + [
            'establishment_id' => $establishment->id, 'kind' => $kind, 'live' => $live, 'year' => $year, 'number' => $number,
            'reference' => ($live ? '' : 'ENSAIO ').($kind === 'invoice' ? 'FT' : 'NC').' '.$year.'/'.$number, 'sale_id' => $saleId,
            'issuer_name' => $establishment->legal_name, 'issuer_trade_name' => $establishment->name === $establishment->legal_name ? null : $establishment->name,
            'issuer_nuit' => $settings->nuit, 'issuer_address' => $establishment->address, 'issuer_contact' => $establishment->contact,
            'authorization' => $settings->authorization, 'taxes' => $taxes->all(), 'net_cents' => $lines->sum('net_cents'), 'tax_cents' => $lines->sum('tax_cents'),
            'total_cents' => $lines->sum('total_cents'), 'operator_id' => $actor->id, 'device_id' => $terminal->id, 'command_id' => $command, 'issued_at' => now(),
        ]);
        foreach ($lines->values() as $position => $line) {
            InvoiceLine::create($line + ['establishment_id' => $establishment->id, 'invoice_id' => $invoice->id, 'position' => $position + 1]);
        }
        if ($printer = PrintQueue::printerFor(Device::find($terminal->id))) {
            $this->queue->enqueue($actor, 'invoice', $invoice->id, $printer, 'auto', $terminal->id, null, null);
        }

        return $invoice;
    }

    private static function clockBehind(Establishment $establishment): bool
    {
        return InvoiceSeries::where('establishment_id', $establishment->id)->where('live', $establishment->live_at !== null)->where('last_issued_at', '>', now())->exists();
    }

    private function result(Sale $sale, Invoice $invoice): array
    {
        return ['type' => 'sale', 'id' => $sale->id, 'invoice_id' => $invoice->id, 'invoice' => $invoice->reference, 'total_cents' => $invoice->total_cents, 'tax_cents' => $invoice->tax_cents];
    }
}
