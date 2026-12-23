<?php

namespace App\Actions\Erp;

use App\Actions\Pos\ExecuteCommand;
use App\Actions\Pos\ManagerApproval;
use App\Models\Product;
use App\Models\ProductionBatch;
use App\Models\ProductionOrder;
use App\Models\StockLot;
use App\Models\User;
use App\Support\LocalDate;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Production for stock (ST-05, PR-06, CT-02). The recipe in force when the order is planned stays with the order.
 * Confirming a parcel consumes its ingredients once; completing it puts the good quantity into a production lot
 * with the cost of what was consumed. A product made for stock is not consumed again when it is sold: it leaves
 * as itself when handed over.
 */
final class Production
{
    public function __construct(private ExecuteCommand $commands, private Consumption $consumption, private StockLedger $ledger, private ManagerApproval $approval) {}

    public function plan(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'production.manage', 'erp.production.planned', $data, function () use ($actor, $data) {
            $product = Product::where('establishment_id', $actor->establishment_id)->where('stock_tracked', true)->find(is_numeric($data['product_id'] ?? null) ? (int) $data['product_id'] : 0);
            if (! $product) {
                throw ValidationException::withMessages(['product_id' => 'Só se produz para stock um produto com controlo de stock.']);
            }
            $recipe = $product->activeRecipe()->first();
            abort_unless($recipe, 409, $product->name.' não tem receita em vigor.');
            $location = StockLedger::location($actor, $data['location_id'] ?? null);
            $quantity = StockLedger::quantity($product, $data['planned_quantity'] ?? null, 'planned_quantity');
            $valid = Validator::make($data, ['notes' => ['nullable', 'string', 'max:500']])->validate();
            $order = ProductionOrder::create(['establishment_id' => $actor->establishment_id, 'product_id' => $product->id, 'recipe_version_id' => $recipe->id,
                'location_id' => $location->id, 'planned_quantity' => $quantity, 'state' => 'planned', 'version' => 1, 'notes' => $valid['notes'] ?? null,
                'created_by' => $actor->id]);

            return ['type' => 'production_order', 'id' => $order->id, 'product_id' => $product->id, 'recipe_version_id' => $recipe->id, 'planned_quantity' => $quantity];
        });
    }

    /** «Confirmar produção» of a parcel: the ingredients for it leave stock now, once (TS-36). */
    public function confirm(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'production.manage', 'erp.production.confirmed', $data, function (int $command) use ($actor, $data) {
            $order = $this->open($actor, $data);
            $quantity = StockLedger::quantity($order->product, $data['quantity'] ?? null);
            abort_if(BigDecimal::of($quantity)->isGreaterThan($order->unconfirmed()), 409, 'A parcela excede o que falta produzir nesta ordem.');
            $batch = ProductionBatch::create(['establishment_id' => $actor->establishment_id, 'production_order_id' => $order->id,
                'sequence' => (int) $order->batches()->max('sequence') + 1, 'quantity' => $quantity, 'state' => 'in_progress',
                'confirmed_by' => $actor->id, 'confirm_command_id' => $command, 'confirmed_at' => now()]);
            $needs = array_map(fn ($line) => $this->consumption->need('production_batch', $batch->id, 'ingredient', $line['product'], $order->recipe_version_id, $order->location_id, $quantity, $line['quantity']),
                $this->consumption->ingredients($order->recipe, $quantity));
            $stock = $this->consumption->issue($actor, $command, $needs, $data, $order->reference().' parcela '.$batch->sequence);
            $batch->update(['cost_cents' => $stock['cost_cents'], 'provisional' => $stock['provisional']]);
            $order->update(['state' => 'in_progress', 'version' => $order->version + 1]);

            return ['type' => 'production_order', 'id' => $order->id, 'batch_id' => $batch->id, 'quantity' => $quantity,
                'cost_cents' => $stock['cost_cents'], 'provisional' => $stock['provisional']];
        });
    }

    /**
     * Good and lost quantities of a parcel. Good output enters a production lot at the cost consumed per good unit
     * (provisional while any ingredient came from an authorised shortage); a loss needs a reason and the manager.
     */
    public function complete(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'production.manage', 'erp.production.completed', $data, function (int $command) use ($actor, $data) {
            $order = $this->open($actor, $data);
            $batch = $order->batches()->where('state', 'in_progress')->lockForUpdate()->find(is_numeric($data['batch_id'] ?? null) ? (int) $data['batch_id'] : 0);
            abort_unless($batch, 409, 'Esta parcela já foi concluída.');
            $product = $order->product;
            $good = StockLedger::quantity($product, $data['good_quantity'] ?? null, 'good_quantity', true);
            $loss = (string) BigDecimal::of($batch->quantity)->minus($good)->toScale(6);
            if (BigDecimal::of($loss)->isNegative()) {
                throw ValidationException::withMessages(['good_quantity' => 'A quantidade boa não pode exceder a parcela.']);
            }
            if (BigDecimal::of($loss)->isPositive()) {
                $this->approval->consume($actor, $command, 'production_loss', ['order' => $order->reference(), 'batch' => $batch->sequence,
                    'quantity' => $batch->quantity, 'good' => $good, 'loss' => $loss], $data, 'stock.adjust.approve');
            }
            $lot = BigDecimal::of($good)->isPositive() ? $this->output($actor, $command, $order, $batch, $good, $data) : null;
            $batch->update(['state' => 'completed', 'good_quantity' => $good, 'loss_quantity' => $loss, 'loss_reason' => BigDecimal::of($loss)->isPositive() ? $data['reason'] : null,
                'output_lot_id' => $lot?->id, 'completed_by' => $actor->id, 'completed_at' => now()]);
            $done = $order->unconfirmed()->isZero() && ! $order->batches()->where('state', 'in_progress')->exists();
            $order->update(['state' => $done ? 'completed' : 'in_progress', 'closed_by' => $done ? $actor->id : null, 'closed_at' => $done ? now() : null,
                'version' => $order->version + 1]);

            return ['type' => 'production_order', 'id' => $order->id, 'batch_id' => $batch->id, 'good' => $good, 'loss' => $loss,
                'lot_id' => $lot?->id, 'unit_cost' => $lot?->unit_cost, 'state' => $order->state];
        });
    }

    /**
     * End an order before everything planned was made. Parcels still in progress were consumed and are written off
     * as an explicit loss with the manager's authorisation; nothing returns to stock (TS-44).
     */
    public function close(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'production.manage', 'erp.production.closed', $data, function (int $command) use ($actor, $data) {
            $order = $this->open($actor, $data);
            $valid = Validator::make($data, ['reason' => ['required', 'string', 'min:5', 'max:500']], [], ['reason' => 'motivo'])->validate();
            $open = $order->batches()->where('state', 'in_progress')->lockForUpdate()->get();
            if ($open->isNotEmpty()) {
                $this->approval->consume($actor, $command, 'production_close_loss', ['order' => $order->reference(),
                    'batches' => $open->map(fn ($batch) => [$batch->sequence, $batch->quantity, $batch->cost_cents])->all()], $data, 'stock.adjust.approve');
            }
            foreach ($open as $batch) {
                $batch->update(['state' => 'completed', 'good_quantity' => '0', 'loss_quantity' => $batch->quantity, 'loss_reason' => 'Ordem encerrada: '.mb_substr($valid['reason'], 0, 470),
                    'completed_by' => $actor->id, 'completed_at' => now()]);
            }
            $made = $order->batches()->where('good_quantity', '>', 0)->exists();
            $order->update(['state' => $made ? 'completed' : 'cancelled', 'closed_by' => $actor->id, 'closed_at' => now(), 'close_reason' => $valid['reason'],
                'version' => $order->version + 1]);

            return ['type' => 'production_order', 'id' => $order->id, 'state' => $order->state, 'written_off' => $open->map(fn ($batch) => [$batch->id, $batch->quantity, $batch->cost_cents])->all()];
        });
    }

    private function open(User $actor, array $data): ProductionOrder
    {
        $order = ProductionOrder::where('establishment_id', $actor->establishment_id)->with(['product', 'recipe'])->lockForUpdate()
            ->findOrFail(is_numeric($data['order_id'] ?? null) ? (int) $data['order_id'] : 0);
        ExecuteCommand::version($order, $data);
        abort_unless(in_array($order->state, ['planned', 'in_progress'], true), 409, 'Esta ordem de produção já está «'.ProductionOrder::STATES[$order->state].'».');

        return $order;
    }

    private function output(User $actor, int $command, ProductionOrder $order, ProductionBatch $batch, string $good, array $data): StockLot
    {
        $product = $order->product;
        $data['lot_code'] = trim((string) ($data['lot_code'] ?? '')) ?: null;
        $data['expires_at'] = trim((string) ($data['expires_at'] ?? '')) ?: null;
        $valid = Validator::make($data, [
            'lot_code' => [Rule::requiredIf($product->lot_tracked), 'nullable', 'string', 'max:60'],
            'expires_at' => [Rule::requiredIf($product->expiry_required), 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.LocalDate::today()],
        ], ['expires_at.after_or_equal' => 'Um lote vencido não entra como stock utilizável.'], ['lot_code' => 'lote', 'expires_at' => 'validade'])->validate();
        $cost = $batch->provisional ? null : (string) BigDecimal::of($batch->cost_cents)->dividedBy(BigDecimal::of($good)->multipliedBy(100), 6, RoundingMode::HalfUp);
        $lot = StockLot::create(['establishment_id' => $actor->establishment_id, 'product_id' => $product->id,
            'lot_code' => $valid['lot_code'] ?? $order->reference().'-'.$batch->sequence, 'expires_at' => $valid['expires_at'] ?? null,
            'origin' => 'production', 'production_batch_id' => $batch->id, 'unit_cost' => $cost, 'received_at' => now(), 'created_by' => $actor->id]);
        $this->ledger->post($actor, $command, $product, $order->location_id, $lot, $good, 'production_output', ['source_type' => 'production_batch', 'source_id' => $batch->id]);

        return $lot;
    }
}
