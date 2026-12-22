<?php

namespace App\Actions\Pos;

use App\Actions\Erp\B2b;
use App\Actions\Erp\Consumption;
use App\Actions\Erp\Credit;
use App\Models\B2bDelivery;
use App\Models\B2bOrder;
use App\Models\B2bOrderLine;
use App\Models\CustomerReceipt;
use App\Models\PaymentAttempt;
use App\Models\ReceiptAllocation;
use App\Models\ReceivingAccount;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\User;
use App\Support\LocalDate;
use App\Support\Money;
use App\Support\PosTerminal;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * B2B money and deliveries at the cash desk (PR-10, AC-15). A deposit is customer credit for the order, received
 * once in the cash session. A partial delivery confirms a sale of the selected quantities and allocates the
 * deposit to it without a new receipt (RN-16); the goods leave when the sale is settled or on approved credit.
 */
final class B2bCounter
{
    public function __construct(private ExecuteCommand $commands, private CashRegister $cash, private B2b $b2b, private Credit $credit, private Consumption $consumption, private Invoices $invoices) {}

    public function deposit(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'payments.record', 'pos.b2b.deposit', $data, function (int $command) use ($actor, $terminal, $data) {
            $session = $this->cash->active($actor, $terminal);
            $order = $this->b2b->order($actor, $data);
            Validator::make($data, ['method' => ['required', Rule::in(['cash', 'mpesa', 'emola', 'card'])]])->validate();
            $amount = Money::cents($data['amount'] ?? null);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Indique um montante superior a zero.']);
            }
            $held = (int) $order->receipts->sum(fn (CustomerReceipt $receipt) => $receipt->state === 'pending' ? $receipt->amount_cents : $receipt->available());
            $open = $order->remainingCents() - $held;
            abort_if($amount > $open, 409, 'O sinal excede o valor ainda não coberto da encomenda ('.Money::display(max(0, $open)).').');
            $values = ['establishment_id' => $actor->establishment_id, 'customer_id' => $order->customer_id, 'b2b_order_id' => $order->id,
                'cash_session_id' => $session->id, 'operator_id' => $actor->id, 'method' => $data['method'], 'amount_cents' => $amount,
                'command_id' => $command, 'created_at' => now()];
            if ($data['method'] === 'cash') {
                $values += ['state' => 'confirmed', 'verified_by' => $actor->id, 'verified_at' => now()];
                $this->cash->movement($actor, $session, $command, 'customer_receipt', $amount, 'Sinal da encomenda '.$order->reference());
            } else {
                Validator::make($data, ['account_id' => ['required', 'integer'], 'external_reference' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9 ._\/-]*$/D']])->validate();
                $account = ReceivingAccount::where('establishment_id', $actor->establishment_id)->where('active', true)->where('method', $data['method'])->findOrFail($data['account_id']);
                $reference = Str::upper(preg_replace('/\s+/', '', trim($data['external_reference'])));
                abort_if(PaymentAttempt::where('receiving_account_id', $account->id)->where('reference_key', $reference)->exists()
                    || CustomerReceipt::where('receiving_account_id', $account->id)->where('reference_key', $reference)->exists(), 409, 'Esta referência já foi registada nesta conta recebedora.');
                $values += ['state' => 'pending', 'receiving_account_id' => $account->id, 'external_reference' => trim($data['external_reference']), 'reference_key' => $reference];
            }
            $receipt = CustomerReceipt::create($values);
            $order->increment('version');
            $session->increment('version');

            return ['type' => 'b2b_order', 'id' => $order->id, 'receipt_id' => $receipt->id, 'state' => $receipt->state, 'amount_cents' => $amount,
                'deposit_available_cents' => $order->fresh(['receipts'])->availableDeposit()];
        });
    }

    /** A digital deposit counts only after the operator confirms it was received (PG-04). */
    public function verifyDeposit(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'payments.verify', 'pos.b2b.deposit_verified', $data, function () use ($actor, $terminal, $data) {
            $this->cash->active($actor, $terminal);
            $receipt = CustomerReceipt::where('establishment_id', $actor->establishment_id)->lockForUpdate()->findOrFail(is_numeric($data['receipt_id'] ?? null) ? (int) $data['receipt_id'] : 0);
            abort_unless($receipt->state === 'pending', 409, 'Este recebimento já foi confirmado.');
            Validator::make($data, ['verified' => ['accepted'], 'evidence' => ['required', 'string', 'min:5', 'max:300']])->validate();
            $receipt->update(['state' => 'confirmed', 'evidence' => $data['evidence'], 'verified_by' => $actor->id, 'verified_at' => now()]);
            B2bOrder::whereKey($receipt->b2b_order_id)->increment('version');

            return ['type' => 'b2b_order', 'id' => $receipt->b2b_order_id, 'receipt_id' => $receipt->id, 'state' => 'confirmed'];
        });
    }

    /**
     * Partial delivery (ERP-08): a sale of the selected quantities, the order's deposit (then the customer's free
     * credit) allocated to it, and the goods handed over now if nothing is left to pay or the order is on credit.
     */
    public function deliver(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'sales.confirm', 'pos.b2b.delivered', $data, function (int $command) use ($actor, $terminal, $data) {
            $session = $this->cash->active($actor, $terminal);
            $order = $this->b2b->order($actor, $data);
            $portions = $this->portions($order, $data);
            $total = 0;
            foreach ($portions as $index => $portion) {
                $line = $portion['line'];
                $delivered = BigDecimal::of($line->delivered_quantity);
                // Cumulative rounding: all deliveries of a line add up to its agreed value.
                $portions[$index]['cents'] = Money::line((string) $delivered->plus($portion['quantity']), $line->unit_price) - Money::line((string) $delivered, $line->unit_price);
                $total += $portions[$index]['cents'];
            }
            $sale = Sale::create(['establishment_id' => $actor->establishment_id, 'cash_session_id' => $session->id, 'operator_id' => $actor->id,
                'customer_id' => $order->customer_id, 'b2b_order_id' => $order->id, 'total_cents' => $total, 'discount_cents' => 0, 'paid_cents' => 0,
                'invoice_name' => $order->customer->name, 'invoice_address' => $order->customer->address,
                'invoice_nuit' => preg_match('/^[0-9]{9}$/D', $nuit = preg_replace('/\s+/', '', (string) $order->customer->tax_id)) ? $nuit : null,
                'version' => 1, 'confirmed_at' => now()]);
            foreach ($portions as $portion) {
                $line = $portion['line'];
                SaleLine::create(['establishment_id' => $actor->establishment_id, 'sale_id' => $sale->id, 'b2b_order_line_id' => $line->id, 'product_id' => $line->product_id,
                    'name' => $line->name, 'unit' => $line->unit, 'quantity' => $portion['quantity'], 'unit_price' => $line->unit_price, 'price_version' => 0,
                    'gross_cents' => $portion['cents'], 'discount_cents' => 0, 'total_cents' => $portion['cents']]);
                $line->update(['delivered_quantity' => (string) BigDecimal::of($line->delivered_quantity)->plus($portion['quantity'])]);
            }
            $allocated = $this->allocate($actor, $command, $order, $sale);
            $credit = $order->payment_terms === 'credit' && $sale->balance() > 0;
            if ($credit) {
                $sale->update(['credit_due_at' => LocalDate::addDays($order->customer->credit_days ?? 0)]);
            }
            $delivery = B2bDelivery::create(['establishment_id' => $actor->establishment_id, 'b2b_order_id' => $order->id, 'sale_id' => $sale->id,
                'state' => 'awaiting_payment', 'created_by' => $actor->id, 'created_at' => now()]);
            $order->load('lines');
            $order->update(['state' => $order->lines->every(fn (B2bOrderLine $line) => ! $line->remaining()->isPositive()) ? 'completed' : 'partially_delivered',
                'version' => $order->version + 1]);
            if ($credit) {
                $this->credit->assertWithinLimit($order->customer, 'Entrega a crédito');
            }
            $stock = null;
            if ($sale->balance() === 0 || $credit) {
                $stock = $this->dispatchDelivery($actor, $command, $delivery, $sale, $data);
            }
            $invoice = $this->invoices->settle($actor, $terminal, $command, $sale);

            return ['type' => 'sale', 'id' => $sale->id, 'b2b_order_id' => $order->id, 'delivery_id' => $delivery->id, 'total_cents' => $total,
                'allocated_cents' => $allocated, 'balance_cents' => $sale->balance(), 'credit_due_at' => $sale->credit_due_at?->toDateString(),
                'state' => $delivery->state, 'stock_cost_cents' => $stock['cost_cents'] ?? 0] + ($invoice ? ['invoice' => $invoice->reference] : []);
        });
    }

    /** Hand over a delivery whose sale was settled at the cash desk afterwards. */
    public function dispatch(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'sales.confirm', 'pos.b2b.dispatched', $data, function (int $command) use ($actor, $terminal, $data) {
            $this->cash->active($actor, $terminal);
            $delivery = B2bDelivery::where('establishment_id', $actor->establishment_id)->lockForUpdate()->findOrFail(is_numeric($data['delivery_id'] ?? null) ? (int) $data['delivery_id'] : 0);
            abort_unless($delivery->state === 'awaiting_payment', 409, 'Esta entrega já saiu.');
            $sale = Sale::whereKey($delivery->sale_id)->lockForUpdate()->firstOrFail();
            abort_if($sale->balance() > 0, 409, 'A venda ainda tem '.Money::display($sale->balance()).' por pagar. Receba o saldo antes de entregar.');
            $stock = $this->dispatchDelivery($actor, $command, $delivery, $sale, $data);
            B2bOrder::whereKey($delivery->b2b_order_id)->increment('version');

            return ['type' => 'sale', 'id' => $sale->id, 'b2b_order_id' => $delivery->b2b_order_id, 'delivery_id' => $delivery->id, 'state' => 'dispatched', 'stock_cost_cents' => $stock['cost_cents'] ?? 0];
        });
    }

    /** @return ?array{cost_cents: int, provisional: bool, issues: list<int>} */
    private function dispatchDelivery(User $actor, int $command, B2bDelivery $delivery, Sale $sale, array $data): ?array
    {
        $received = Validator::make($data, ['received_by' => ['required', 'string', 'max:120']], [], ['received_by' => 'recebido por'])->validate()['received_by'];
        $stock = null;
        if (Consumption::active($actor)) {
            $needs = [];
            foreach (SaleLine::where('sale_id', $sale->id)->with('product')->get() as $line) {
                array_push($needs, ...$this->consumption->needs($line->product, (string) $line->quantity, 'sale_line', $line->id, 'counter'));
            }
            $stock = $this->consumption->issue($actor, $command, $needs, $data, 'Entrega B2B · venda '.$sale->id);
        }
        $delivery->update(['state' => 'dispatched', 'received_by' => $received, 'dispatched_by' => $actor->id, 'dispatched_at' => now()]);

        return $stock;
    }

    /** Deposit of this order first, then the customer's credit no longer held by an open order. Never more than received. */
    private function allocate(User $actor, int $command, B2bOrder $order, Sale $sale): int
    {
        $free = CustomerReceipt::where('customer_id', $order->customer_id)->where('state', 'confirmed')->whereRaw('allocated_cents + refunded_cents < amount_cents')
            ->where(fn ($q) => $q->whereNull('b2b_order_id')->orWhereHas('order', fn ($o) => $o->whereNotIn('state', B2bOrder::OPEN_STATES)))
            ->lockForUpdate()->orderBy('id')->get();
        $own = CustomerReceipt::where('b2b_order_id', $order->id)->where('state', 'confirmed')->whereRaw('allocated_cents + refunded_cents < amount_cents')->lockForUpdate()->orderBy('id')->get();
        $left = $sale->total_cents;
        $allocated = 0;
        foreach ($own->concat($free) as $receipt) {
            $amount = min($left, $receipt->available());
            if ($amount <= 0) {
                continue;
            }
            ReceiptAllocation::create(['establishment_id' => $actor->establishment_id, 'customer_receipt_id' => $receipt->id, 'sale_id' => $sale->id,
                'amount_cents' => $amount, 'command_id' => $command, 'created_at' => now()]);
            $receipt->update(['allocated_cents' => $receipt->allocated_cents + $amount]);
            $left -= $amount;
            $allocated += $amount;
        }
        if ($allocated > 0) {
            $sale->update(['paid_cents' => $allocated, 'version' => $sale->version + 1]);
        }

        return $allocated;
    }

    /** @return list<array{line: B2bOrderLine, quantity: string, cents?: int}> */
    private function portions(B2bOrder $order, array $data): array
    {
        $selected = collect($data['quantities'] ?? [])->filter(fn ($value) => is_scalar($value) && trim((string) $value) !== '' && ! preg_match('/^0+([.,]0+)?$/D', trim((string) $value)));
        if ($selected->isEmpty()) {
            throw ValidationException::withMessages(['quantities' => 'Indique a quantidade a entregar de pelo menos um produto.']);
        }
        $portions = [];
        foreach ($selected as $id => $value) {
            $line = $order->lines->firstWhere('id', (int) $id);
            abort_unless($line, 404);
            $quantity = Orders::quantity($line->unit, str_replace(',', '.', trim((string) $value)), 'quantities.'.$id);
            abort_if(BigDecimal::of($quantity)->isGreaterThan($line->remaining()), 409, 'A quantidade de '.$line->name.' excede o que falta entregar ('.Money::quantityDisplay((string) $line->remaining()).' '.$line->unit.').');
            $portions[] = ['line' => $line, 'quantity' => $quantity];
        }

        return $portions;
    }
}
