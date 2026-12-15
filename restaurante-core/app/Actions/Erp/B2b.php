<?php

namespace App\Actions\Erp;

use App\Actions\Pos\Catalog;
use App\Actions\Pos\ExecuteCommand;
use App\Actions\Pos\ManagerApproval;
use App\Actions\Pos\Orders;
use App\Models\B2bOrder;
use App\Models\B2bOrderLine;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\Quotation;
use App\Models\QuotationLine;
use App\Models\User;
use App\Support\LocalDate;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * B2B quotations and orders (PR-10, ERP-08). A quotation fixes prices and terms with an explicit validity; accepting
 * it creates the order once (TS-45). Production is generated only by an explicit action, for what is still missing.
 */
final class B2b
{
    public const MAX_LINES = 50;

    public function __construct(private ExecuteCommand $commands, private ManagerApproval $approval, private Credit $credit) {}

    /** Create or edit a draft quotation. Prices default to the catalogue; a negotiated price is checked when issuing. */
    public function saveQuotation(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'b2b.manage', 'erp.quotation.saved', $data, function () use ($actor, $data) {
            $quotation = filled($data['quotation_id'] ?? null) ? $this->quotation($actor, $data, ['draft']) : null;
            if (! $quotation) {
                $customer = Customer::where('establishment_id', $actor->establishment_id)->where('active', true)->find(is_numeric($data['customer_id'] ?? null) ? (int) $data['customer_id'] : 0);
                if (! $customer) {
                    throw ValidationException::withMessages(['customer_id' => 'Escolha um cliente ativo.']);
                }
            }
            $valid = Validator::make($data, [
                'payment_terms' => ['required', Rule::in(array_keys(Quotation::TERMS))],
                'valid_until' => ['nullable', 'date_format:Y-m-d'], 'expected_at' => ['nullable', 'date_format:Y-m-d'],
                'terms' => ['nullable', 'string', 'max:500'], 'lines' => ['required', 'array', 'max:'.self::MAX_LINES],
            ], [], ['payment_terms' => 'condição de pagamento', 'valid_until' => 'validade', 'expected_at' => 'previsão de entrega', 'terms' => 'condições'])->validate();
            $lines = $this->lines($actor, $valid['lines']);
            $fields = ['payment_terms' => $valid['payment_terms'], 'valid_until' => $valid['valid_until'] ?? null, 'expected_at' => $valid['expected_at'] ?? null,
                'terms' => $valid['terms'] ?? null, 'total_cents' => array_sum(array_column($lines, 'total_cents'))];
            abort_if($fields['total_cents'] > Money::MAX_CENTS, 422, 'O total excede o limite de ensaio.');
            if ($quotation) {
                $before = $quotation->only(['payment_terms', 'valid_until', 'total_cents']);
                $quotation->update($fields + ['version' => $quotation->version + 1]);
                $quotation->lines()->delete();
            } else {
                $before = null;
                $quotation = Quotation::create($fields + ['establishment_id' => $actor->establishment_id, 'customer_id' => $customer->id, 'revision' => 1,
                    'state' => 'draft', 'version' => 1, 'created_by' => $actor->id]);
                $quotation->update(['series' => $quotation->id]);
            }
            foreach ($lines as $line) {
                QuotationLine::create($line + ['establishment_id' => $actor->establishment_id, 'quotation_id' => $quotation->id]);
            }

            return ['type' => 'quotation', 'id' => $quotation->id, 'total_cents' => $quotation->total_cents, 'lines' => count($lines), 'before' => $before];
        });
    }

    /**
     * Issue to the customer: validity is explicit and not in the past. Credit terms need the customer's approved
     * credit. A price below the catalogue needs someone with prices.change (04-PERFIS).
     */
    public function issue(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'b2b.manage', 'erp.quotation.issued', $data, function (int $command) use ($actor, $data) {
            $quotation = $this->quotation($actor, $data, ['draft']);
            if (! $quotation->valid_until || LocalDate::past($quotation->valid_until)) {
                throw ValidationException::withMessages(['valid_until' => 'Indique uma validade a partir de hoje antes de emitir a cotação.']);
            }
            abort_if($quotation->lines->isEmpty(), 409, 'A cotação não tem produtos.');
            abort_if($quotation->payment_terms === 'credit' && ! $quotation->customer->creditEnabled(), 409, 'O crédito de '.$quotation->customer->name.' não está autorizado. Use pagamento antes da entrega ou peça ao gerente o limite e o prazo.');
            $special = $quotation->lines->filter(fn (QuotationLine $line) => BigDecimal::of($line->unit_price)->isLessThan($line->catalog_price));
            if ($special->isNotEmpty() && ! $actor->hasPermission('prices.change')) {
                $this->approval->consume($actor, $command, 'quotation_price', ['quotation' => $quotation->reference(),
                    'lines' => $special->map(fn ($line) => [$line->product_id, $line->quantity, $line->unit_price, $line->catalog_price])->values()->all(),
                    'total_cents' => $quotation->total_cents], $data, 'prices.change');
            }
            $quotation->update(['state' => 'issued', 'issued_by' => $actor->id, 'issued_at' => now(), 'version' => $quotation->version + 1]);

            return ['type' => 'quotation', 'id' => $quotation->id, 'reference' => $quotation->reference(), 'total_cents' => $quotation->total_cents,
                'valid_until' => $quotation->valid_until->toDateString(), 'special_prices' => $special->count()];
        });
    }

    /** New revision copied from the latest version, if issued, expired or rejected. The issued one is superseded. */
    public function revise(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'b2b.manage', 'erp.quotation.revised', $data, function () use ($actor, $data) {
            $source = $this->quotation($actor, $data, ['issued', 'rejected']);
            abort_if(Quotation::where('series', $source->series)->where('state', 'draft')->exists(), 409, 'Já existe uma versão em rascunho desta cotação.');
            abort_if(Quotation::where('series', $source->series)->where('state', 'accepted')->exists(), 409, 'Esta cotação já foi aceite. Alterações à encomenda não se fazem por nova versão.');
            // Only from the latest version: reviving an older one would leave two live versions, each acceptable.
            $latest = (int) Quotation::where('series', $source->series)->max('revision');
            abort_unless($source->revision === $latest, 409, 'Só se cria nova versão a partir da mais recente (v'.$latest.').');
            $copy = Quotation::create($source->only(['establishment_id', 'customer_id', 'series', 'payment_terms', 'expected_at', 'terms', 'total_cents'])
                + ['revision' => (int) Quotation::where('series', $source->series)->max('revision') + 1, 'state' => 'draft', 'version' => 1, 'created_by' => $actor->id]);
            foreach ($source->lines as $line) {
                QuotationLine::create($line->only(['establishment_id', 'product_id', 'name', 'unit', 'quantity', 'unit_price', 'catalog_price', 'total_cents']) + ['quotation_id' => $copy->id]);
            }
            if ($source->state === 'issued') {
                $source->update(['state' => 'superseded', 'version' => $source->version + 1]);
            }

            return ['type' => 'quotation', 'id' => $copy->id, 'from' => $source->id, 'revision' => $copy->revision];
        });
    }

    public function reject(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'b2b.manage', 'erp.quotation.rejected', $data, function () use ($actor, $data) {
            $quotation = $this->quotation($actor, $data, ['issued']);
            $note = Validator::make($data, ['note' => ['nullable', 'string', 'max:300']])->validate()['note'] ?? null;
            $quotation->update(['state' => 'rejected', 'decided_by' => $actor->id, 'decided_at' => now(), 'decision_note' => $note, 'version' => $quotation->version + 1]);

            return ['type' => 'quotation', 'id' => $quotation->id, 'state' => 'rejected'];
        });
    }

    /**
     * Customer accepted this version: the order is created once with the quotation's quantities, prices and terms.
     * An expired version needs an explicit renewal. Credit terms check the limit with the new commitment (RN-17).
     */
    public function accept(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'b2b.manage', 'erp.quotation.accepted', $data, function () use ($actor, $data) {
            $quotation = $this->quotation($actor, $data, ['issued', 'accepted']);
            abort_if($quotation->state === 'accepted', 409, 'Esta cotação já foi aceite: a encomenda '.$quotation->order?->reference().' já existe.');
            abort_if(Quotation::where('series', $quotation->series)->where('state', 'accepted')->exists(), 409, 'Outra versão desta cotação já foi aceite.');
            abort_if($quotation->expired(), 409, 'A cotação expirou em '.$quotation->valid_until->format('d/m/Y').'. Crie uma nova versão com nova validade.');
            $note = Validator::make($data, ['note' => ['nullable', 'string', 'max:300']], [], ['note' => 'aceite por'])->validate()['note'] ?? null;
            $order = B2bOrder::create(['establishment_id' => $actor->establishment_id, 'customer_id' => $quotation->customer_id, 'quotation_id' => $quotation->id,
                'payment_terms' => $quotation->payment_terms, 'state' => 'confirmed', 'expected_at' => $quotation->expected_at, 'terms' => $quotation->terms,
                'total_cents' => $quotation->total_cents, 'version' => 1, 'created_by' => $actor->id]);
            foreach ($quotation->lines as $line) {
                B2bOrderLine::create($line->only(['establishment_id', 'product_id', 'name', 'unit', 'quantity', 'unit_price']) + ['b2b_order_id' => $order->id]);
            }
            $quotation->update(['state' => 'accepted', 'decided_by' => $actor->id, 'decided_at' => now(), 'decision_note' => $note, 'version' => $quotation->version + 1]);
            if ($order->payment_terms === 'credit') {
                $this->credit->assertWithinLimit($quotation->customer, 'Encomenda a crédito');
            }

            return ['type' => 'b2b_order', 'id' => $order->id, 'quotation_id' => $quotation->id, 'total_cents' => $order->total_cents, 'payment_terms' => $order->payment_terms];
        });
    }

    /** «Gerar produção»: plans only the quantity of a line not yet covered by production (ERP-08). */
    public function produce(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'production.manage', 'erp.b2b.production', $data, function () use ($actor, $data) {
            $order = $this->order($actor, $data);
            $line = $order->lines->firstWhere('id', is_numeric($data['line_id'] ?? null) ? (int) $data['line_id'] : 0);
            abort_unless($line, 404);
            $product = Product::where('establishment_id', $actor->establishment_id)->where('stock_tracked', true)->find($line->product_id);
            abort_unless($product, 409, $line->name.' não é um produto com controlo de stock: não se produz para stock.');
            $recipe = $product->activeRecipe()->first();
            abort_unless($recipe, 409, $line->name.' não tem receita em vigor.');
            $missing = $line->remaining()->minus($line->planned());
            abort_unless($missing->isPositive(), 409, 'A produção já cobre o que falta entregar de '.$line->name.'.');
            $location = StockLedger::location($actor, $data['location_id'] ?? null);
            $production = ProductionOrder::create(['establishment_id' => $actor->establishment_id, 'product_id' => $product->id, 'recipe_version_id' => $recipe->id,
                'location_id' => $location->id, 'planned_quantity' => (string) $missing->toScale(6), 'state' => 'planned', 'version' => 1,
                'notes' => mb_substr('Para '.$order->reference().' · '.$order->customer->name, 0, 500), 'created_by' => $actor->id, 'b2b_order_line_id' => $line->id]);
            if ($order->state === 'confirmed') {
                $order->state = 'in_progress';
            }
            $order->version++;
            $order->save();

            return ['type' => 'b2b_order', 'id' => $order->id, 'production_order_id' => $production->id, 'planned_quantity' => $production->planned_quantity];
        });
    }

    /**
     * Cancel what was not delivered. Delivered quantities and their sales stay; deposit not yet allocated remains the
     * customer's credit until a refund or another use is decided (ERP-08: never lost by default).
     */
    public function cancelRemaining(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'b2b.manage', 'erp.b2b.cancelled', $data, function (int $command) use ($actor, $data) {
            $order = $this->order($actor, $data);
            $remaining = $order->lines->filter(fn (B2bOrderLine $line) => $line->remaining()->isPositive());
            abort_if($remaining->isEmpty(), 409, 'Não há quantidades por entregar nesta encomenda.');
            $this->approval->consume($actor, $command, 'b2b_cancel', ['order' => $order->reference(), 'version' => $order->version,
                'lines' => $remaining->map(fn ($line) => [$line->id, (string) $line->remaining()])->values()->all(), 'deposit_available' => $order->availableDeposit()], $data, 'sales.reverse.approve');
            foreach ($remaining as $line) {
                $line->update(['cancelled_quantity' => (string) BigDecimal::of($line->cancelled_quantity)->plus($line->remaining())]);
            }
            $delivered = $order->lines->contains(fn ($line) => BigDecimal::of($line->delivered_quantity)->isPositive());
            $order->update(['state' => $delivered ? 'completed' : 'cancelled', 'closed_by' => $actor->id, 'closed_at' => now(), 'close_reason' => $data['reason'],
                'version' => $order->version + 1]);

            return ['type' => 'b2b_order', 'id' => $order->id, 'state' => $order->state, 'deposit_left_cents' => $order->availableDeposit()];
        });
    }

    /** @param  list<string>  $states */
    private function quotation(User $actor, array $data, array $states): Quotation
    {
        $quotation = Quotation::where('establishment_id', $actor->establishment_id)->with(['customer', 'lines', 'order'])->lockForUpdate()
            ->findOrFail(is_numeric($data['quotation_id'] ?? null) ? (int) $data['quotation_id'] : 0);
        ExecuteCommand::version($quotation, $data);
        abort_unless(in_array($quotation->state, $states, true), 409, 'Esta cotação está «'.$quotation->displayState().'».');

        return $quotation;
    }

    public function order(User $actor, array $data): B2bOrder
    {
        $order = B2bOrder::where('establishment_id', $actor->establishment_id)->with(['customer', 'lines.productionOrders', 'receipts'])->lockForUpdate()
            ->findOrFail(is_numeric($data['order_id'] ?? null) ? (int) $data['order_id'] : 0);
        ExecuteCommand::version($order, $data);
        abort_unless($order->isOpen(), 409, 'A encomenda '.$order->reference().' está «'.B2bOrder::STATES[$order->state].'».');

        return $order;
    }

    /**
     * @param  array<mixed>  $rows
     * @return list<array{product_id: int, name: string, unit: string, quantity: string, unit_price: string, catalog_price: string, total_cents: int}>
     */
    private function lines(User $actor, array $rows): array
    {
        $lines = [];
        foreach (array_values($rows) as $index => $row) {
            $field = 'lines.'.$index;
            if (! is_array($row) || blank($row['product_id'] ?? null)) {
                continue;
            }
            $product = Product::where('establishment_id', $actor->establishment_id)->where('active', true)->find(is_numeric($row['product_id']) ? (int) $row['product_id'] : 0);
            if (! $product) {
                throw ValidationException::withMessages([$field.'.product_id' => 'Escolha um produto ativo.']);
            }
            if (isset($lines[$product->id])) {
                throw ValidationException::withMessages([$field.'.product_id' => 'Cada produto aparece uma só vez.']);
            }
            $catalog = Catalog::currentPrice($product);
            if (! $catalog) {
                throw ValidationException::withMessages([$field.'.product_id' => $product->name.' ainda não tem preço em vigor.']);
            }
            $quantity = Orders::quantity($product->base_unit, is_string($row['quantity'] ?? null) ? str_replace(',', '.', trim($row['quantity'])) : ($row['quantity'] ?? null), $field.'.quantity');
            $price = blank($row['unit_price'] ?? null) ? (string) BigDecimal::of($catalog->unit_price)->toScale(2)
                : Money::decimal(str_replace(',', '.', trim((string) $row['unit_price'])), $field.'.unit_price');
            $lines[$product->id] = ['product_id' => $product->id, 'name' => $product->name, 'unit' => $product->base_unit, 'quantity' => $quantity,
                'unit_price' => $price, 'catalog_price' => $catalog->unit_price, 'total_cents' => Money::line($quantity, $price)];
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Indique pelo menos um produto.']);
        }

        return array_values($lines);
    }
}
