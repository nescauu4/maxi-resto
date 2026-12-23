<?php

namespace App\Actions\Erp;

use App\Actions\Pos\ExecuteCommand;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\PurchaseLine;
use App\Models\PurchaseOrder;
use App\Models\StockLot;
use App\Models\Supplier;
use App\Models\User;
use App\Support\LocalDate;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Purchases (ST-08, ERP-03): the stock team drafts and submits, the manager approves a revision, and the delivery
 * is received integrally in one confirmation (PR-09/RN-13). A mismatching delivery is recorded as a divergence and
 * moves no stock.
 */
final class Purchasing
{
    public function __construct(private ExecuteCommand $commands, private StockLedger $ledger) {}

    public function supplier(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'purchases.manage', 'erp.supplier.saved', $data, function () use ($actor, $data) {
            $supplier = isset($data['id']) ? Supplier::where('establishment_id', $actor->establishment_id)->lockForUpdate()->findOrFail($data['id']) : new Supplier;
            if ($supplier->exists) {
                ExecuteCommand::version($supplier, $data);
            }
            $data['code'] = Str::upper(trim((string) ($data['code'] ?? '')));
            $valid = Validator::make($data, [
                'code' => ['required', 'regex:/^[A-Z0-9_-]{1,40}$/', Rule::unique('suppliers', 'code')->where('establishment_id', $actor->establishment_id)->ignore($supplier->id)],
                'name' => ['required', 'string', 'max:160'], 'contact' => ['nullable', 'string', 'max:120'],
                'tax_id' => ['nullable', 'string', 'max:40'], 'payment_terms' => ['nullable', 'string', 'max:200'],
                'active' => ['required', 'boolean'],
            ])->validate();
            $before = $supplier->exists ? $supplier->only(array_keys($valid)) : [];
            $supplier->fill($valid + ['establishment_id' => $actor->establishment_id]);
            $supplier->version = $supplier->exists ? $supplier->version + 1 : 1;
            $supplier->save();

            return ['type' => 'supplier', 'id' => $supplier->id, 'before' => $before, 'code' => $supplier->code, 'name' => $supplier->name, 'active' => $supplier->active];
        });
    }

    /** Create or edit a draft purchase. Blank rows are ignored; a product appears once. */
    public function save(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'purchases.manage', 'erp.purchase.saved', $data, function () use ($actor, $data) {
            $purchase = isset($data['id']) ? $this->purchase($actor, $data['id']) : new PurchaseOrder;
            if ($purchase->exists) {
                ExecuteCommand::version($purchase, $data);
                abort_unless($purchase->state === 'draft', 409, 'Só um rascunho pode ser alterado. Reabra a compra para criar uma nova revisão.');
            }
            $valid = Validator::make($data, [
                'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('establishment_id', $actor->establishment_id)->where('active', true)],
                'expected_at' => ['nullable', 'date_format:Y-m-d'], 'notes' => ['nullable', 'string', 'max:500'],
                'lines' => ['required', 'array', 'max:100'],
            ])->validate();
            $location = StockLedger::location($actor, $data['location_id'] ?? null);
            $rows = [];
            foreach ($data['lines'] as $index => $row) {
                if (! is_array($row) || (blank($row['product_id'] ?? null) && blank($row['quantity'] ?? null))) {
                    continue;
                }
                $product = StockLedger::product($actor, $row['product_id'] ?? null, "lines.$index.product_id");
                if (! $product->active || isset($rows[$product->id])) {
                    throw ValidationException::withMessages(["lines.$index.product_id" => 'Use cada produto ativo uma só vez por compra.']);
                }
                $quantity = StockLedger::quantity($product, $row['quantity'] ?? null, "lines.$index.quantity");
                $cost = Money::decimal(is_string($row['unit_cost'] ?? null) ? str_replace(',', '.', trim($row['unit_cost'])) : ($row['unit_cost'] ?? null), "lines.$index.unit_cost", 6, 12);
                $rows[$product->id] = ['product_id' => $product->id, 'quantity' => $quantity, 'unit_cost' => $cost, 'total_cents' => Money::line($quantity, $cost)];
            }
            if ($rows === []) {
                throw ValidationException::withMessages(['lines' => 'Adicione pelo menos um produto à compra.']);
            }
            $before = $purchase->exists ? $this->snapshot($purchase) : [];
            $purchase->fill([
                'establishment_id' => $actor->establishment_id, 'supplier_id' => $valid['supplier_id'], 'location_id' => $location->id,
                'expected_at' => $valid['expected_at'] ?? null, 'notes' => $valid['notes'] ?? null, 'total_cents' => array_sum(array_column($rows, 'total_cents')),
            ]);
            if (! $purchase->exists) {
                $purchase->created_by = $actor->id;
                $purchase->revision = 1;
            }
            $purchase->version = $purchase->exists ? $purchase->version + 1 : 1;
            $purchase->save();
            $purchase->lines()->delete();
            foreach ($rows as $row) {
                PurchaseLine::create($row + ['establishment_id' => $actor->establishment_id, 'purchase_order_id' => $purchase->id, 'revision' => $purchase->revision]);
            }

            return ['type' => 'purchase_order', 'id' => $purchase->id, 'before' => $before, 'after' => $this->snapshot($purchase->fresh())];
        });
    }

    public function submit(User $actor, array $data): array
    {
        return $this->transition($actor, $data, 'purchases.manage', 'erp.purchase.submitted', ['draft'], 'submitted', function (PurchaseOrder $purchase) use ($actor) {
            $purchase->fill(['submitted_by' => $actor->id, 'submitted_at' => now(), 'state_reason' => null]);
        });
    }

    /** The manager approves exactly the lines of the current revision; the snapshot is what receipt must match. */
    public function approve(User $actor, array $data): array
    {
        return $this->transition($actor, $data, 'purchases.approve', 'erp.purchase.approved', ['submitted'], 'approved', function (PurchaseOrder $purchase) use ($actor) {
            $purchase->fill(['approved_by' => $actor->id, 'approved_at' => now(), 'approved_revision' => $purchase->revision, 'approved_snapshot' => $this->snapshot($purchase)]);
        });
    }

    /** Send a submitted purchase back to draft with the manager's reason. */
    public function returnToDraft(User $actor, array $data): array
    {
        return $this->transition($actor, $data, 'purchases.approve', 'erp.purchase.returned', ['submitted'], 'draft', fn () => null, true);
    }

    /** Change an approved purchase before receipt: a new revision that needs a new approval. */
    public function reopen(User $actor, array $data): array
    {
        return $this->transition($actor, $data, 'purchases.manage', 'erp.purchase.reopened', ['approved'], 'draft', function (PurchaseOrder $purchase) {
            $revision = $purchase->revision + 1;
            foreach ($purchase->lines()->get() as $line) {
                $line->update(['current' => false]);
                PurchaseLine::create($line->only(['establishment_id', 'purchase_order_id', 'product_id', 'quantity', 'unit_cost', 'total_cents']) + ['revision' => $revision]);
            }
            $purchase->fill(['revision' => $revision, 'approved_by' => null, 'approved_at' => null, 'submitted_by' => null, 'submitted_at' => null]);
        }, true);
    }

    public function cancel(User $actor, array $data): array
    {
        return $this->transition($actor, $data, 'purchases.approve', 'erp.purchase.cancelled', ['draft', 'submitted', 'approved'], 'cancelled', function (PurchaseOrder $purchase) use ($actor) {
            $purchase->fill(['cancelled_by' => $actor->id, 'cancelled_at' => now()]);
        }, true);
    }

    /**
     * Check a delivery against every approved line. Only an exact match confirms: lots with the line's purchase
     * cost and receipt movements are created at once. Any difference records a divergence and no stock (TS-33).
     * Missing lot or expiry, or an expired lot, refuses the whole check (TS-34).
     */
    public function receive(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'stock.receive', 'erp.purchase.received', $data, function (int $command) use ($actor, $data) {
            $purchase = $this->purchase($actor, $data['id'] ?? 0);
            ExecuteCommand::version($purchase, $data);
            abort_unless($purchase->state === 'approved', 409, 'Só uma compra aprovada pode ser recebida.');
            $valid = Validator::make($data, [
                'document_reference' => ['required', 'string', 'max:80'], 'notes' => ['nullable', 'string', 'max:500'], 'lines' => ['required', 'array'],
            ])->validate();
            $checked = [];
            $errors = [];
            foreach ($purchase->lines()->with('product')->get() as $line) {
                $row = $data['lines'][$line->id] ?? null;
                $field = "lines.{$line->id}";
                if (! is_array($row)) {
                    $errors["$field.quantity"] = 'Indique a quantidade recebida de '.$line->product->name.' (0 se não chegou).';

                    continue;
                }
                try {
                    $quantity = StockLedger::quantity($line->product, $row['quantity'] ?? null, "$field.quantity", true);
                } catch (ValidationException $e) {
                    $errors += $e->errors();

                    continue;
                }
                $lot = trim((string) ($row['lot_code'] ?? '')) ?: null;
                $expires = trim((string) ($row['expires_at'] ?? '')) ?: null;
                $arrived = BigDecimal::of($quantity)->isPositive();
                if ($arrived && $line->product->lot_tracked && ! $lot) {
                    $errors["$field.lot_code"] = 'O lote de '.$line->product->name.' é obrigatório.';
                }
                if ($lot && mb_strlen($lot) > 60) {
                    $errors["$field.lot_code"] = 'O lote tem no máximo 60 caracteres.';
                }
                if ($arrived && $line->product->expiry_required && ! $expires) {
                    $errors["$field.expires_at"] = 'A validade de '.$line->product->name.' é obrigatória.';
                }
                if ($expires && Validator::make(['d' => $expires], ['d' => ['date_format:Y-m-d', 'after_or_equal:'.LocalDate::today()]])->fails()) {
                    $errors["$field.expires_at"] = 'Validade inválida ou já vencida: um lote vencido não entra como stock utilizável.';
                }
                $checked[] = ['line' => $line, 'quantity' => $quantity, 'lot_code' => $lot, 'expires_at' => $expires];
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
            $differences = array_values(array_filter($checked, fn ($row) => BigDecimal::of($row['quantity'])->compareTo($row['line']->quantity) !== 0));
            $receipt = GoodsReceipt::create([
                'establishment_id' => $actor->establishment_id, 'purchase_order_id' => $purchase->id, 'revision' => $purchase->revision,
                'state' => $differences ? 'divergent' : 'confirmed', 'document_reference' => $valid['document_reference'],
                'notes' => $valid['notes'] ?? null, 'received_by' => $actor->id, 'command_id' => $command, 'created_at' => now(),
            ]);
            foreach ($checked as $row) {
                $lot = null;
                if (! $differences) {
                    $lot = StockLot::create([
                        'establishment_id' => $actor->establishment_id, 'product_id' => $row['line']->product_id, 'lot_code' => $row['lot_code'],
                        'expires_at' => $row['expires_at'], 'origin' => 'receipt', 'supplier_id' => $purchase->supplier_id, 'goods_receipt_id' => $receipt->id,
                        'unit_cost' => $row['line']->unit_cost, 'received_at' => now(), 'created_by' => $actor->id,
                    ]);
                    $this->ledger->post($actor, $command, $row['line']->product, $purchase->location_id, $lot, $row['quantity'], 'receipt',
                        ['source_type' => 'goods_receipt', 'source_id' => $receipt->id]);
                }
                GoodsReceiptLine::create([
                    'establishment_id' => $actor->establishment_id, 'goods_receipt_id' => $receipt->id, 'purchase_line_id' => $row['line']->id,
                    'quantity' => $row['quantity'], 'lot_code' => $row['lot_code'], 'expires_at' => $row['expires_at'], 'lot_id' => $lot?->id,
                ]);
            }
            $purchase->update(($differences ? [] : ['state' => 'received', 'received_by' => $actor->id, 'received_at' => now()]) + ['version' => $purchase->version + 1]);

            return ['type' => 'purchase_order', 'id' => $purchase->id, 'receipt_id' => $receipt->id, 'state' => $purchase->state,
                'divergent' => (bool) $differences, 'differences' => array_map(fn ($row) => ['product_id' => $row['line']->product_id,
                    'approved' => $row['line']->quantity, 'received' => $row['quantity']], $differences)];
        });
    }

    private function transition(User $actor, array $data, string $permission, string $name, array $from, string $to, callable $change, bool $reason = false): array
    {
        return $this->commands->run($actor, null, $permission, $name, $data, function () use ($actor, $data, $from, $to, $change, $reason) {
            $purchase = $this->purchase($actor, $data['id'] ?? 0);
            ExecuteCommand::version($purchase, $data);
            abort_unless(in_array($purchase->state, $from, true), 409, 'A compra mudou de estado. Atualize a página.');
            abort_if($to !== 'cancelled' && $purchase->lines()->doesntExist(), 409, 'A compra não tem linhas.');
            if ($reason) {
                Validator::make($data, ['reason' => ['required', 'string', 'min:5', 'max:500']])->validate();
            }
            $before = ['state' => $purchase->state, 'revision' => $purchase->revision];
            $change($purchase);
            $purchase->fill(['state' => $to, 'version' => $purchase->version + 1, 'state_reason' => $reason ? $data['reason'] : $purchase->state_reason]);
            $purchase->save();

            return ['type' => 'purchase_order', 'id' => $purchase->id, 'before' => $before, 'state' => $to, 'revision' => $purchase->revision, 'total_cents' => $purchase->total_cents];
        });
    }

    private function purchase(User $actor, mixed $id): PurchaseOrder
    {
        return PurchaseOrder::where('establishment_id', $actor->establishment_id)->lockForUpdate()->findOrFail(is_numeric($id) ? (int) $id : 0);
    }

    private function snapshot(PurchaseOrder $purchase): array
    {
        return ['revision' => $purchase->revision, 'supplier_id' => $purchase->supplier_id, 'location_id' => $purchase->location_id, 'total_cents' => $purchase->total_cents,
            'lines' => $purchase->lines()->get(['product_id', 'quantity', 'unit_cost', 'total_cents'])->toArray()];
    }
}
