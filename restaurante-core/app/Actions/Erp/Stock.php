<?php

namespace App\Actions\Erp;

use App\Actions\Pos\ExecuteCommand;
use App\Actions\Pos\ManagerApproval;
use App\Models\Establishment;
use App\Models\ShortageCase;
use App\Models\StockBalance;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\User;
use App\Support\LocalDate;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Stock operations outside purchases: transfers, approved waste/adjustments, entries without purchase and shortage regularisation. */
final class Stock
{
    public function __construct(private ExecuteCommand $commands, private StockLedger $ledger, private ManagerApproval $approval) {}

    /** Immediate transfer: −q at origin and +q at destination per lot, same cost, one transaction (CT-01, TS-40). */
    public function transfer(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'stock.transfer', 'erp.stock.transferred', $data, function (int $command) use ($actor, $data) {
            $product = StockLedger::product($actor, $data['product_id'] ?? null);
            $from = StockLedger::location($actor, $data['from_location_id'] ?? null, 'from_location_id');
            $to = StockLedger::location($actor, $data['to_location_id'] ?? null, 'to_location_id');
            if ($from->id === $to->id) {
                throw ValidationException::withMessages(['to_location_id' => 'Escolha um destino diferente da origem.']);
            }
            $quantity = StockLedger::quantity($product, $data['quantity'] ?? null);
            $valid = Validator::make($data, ['reason' => ['nullable', 'string', 'max:500']])->validate();
            $plan = $this->ledger->allocate($product, $from->id, $quantity);
            abort_if(BigDecimal::of($plan['missing'])->isPositive(), 409, 'Stock utilizável insuficiente em '.$from->name.': faltam '.str_replace('.', ',', (string) BigDecimal::of($plan['missing'])->strippedOfTrailingZeros()).' '.$product->base_unit.'. Lotes vencidos não são transferidos.');
            $transfer = StockTransfer::create([
                'establishment_id' => $actor->establishment_id, 'product_id' => $product->id, 'from_location_id' => $from->id, 'to_location_id' => $to->id,
                'quantity' => $quantity, 'reason' => $valid['reason'] ?? null, 'actor_id' => $actor->id, 'command_id' => $command, 'created_at' => now(),
            ]);
            $meta = ['source_type' => 'stock_transfer', 'source_id' => $transfer->id, 'reason' => $valid['reason'] ?? null];
            foreach ($plan['allocations'] as $part) {
                $this->ledger->post($actor, $command, $product, $from->id, $part['lot'], '-'.$part['quantity'], 'transfer_out', $meta);
                $this->ledger->post($actor, $command, $product, $to->id, $part['lot'], $part['quantity'], 'transfer_in', $meta);
            }

            return ['type' => 'stock_transfer', 'id' => $transfer->id, 'product_id' => $product->id, 'quantity' => $quantity,
                'from' => $from->code, 'to' => $to->code, 'lots' => array_map(fn ($part) => [$part['lot']->id, $part['quantity']], $plan['allocations'])];
        });
    }

    /**
     * Waste or adjustment of one lot at one location, with reason and the manager's authorisation (ST-09).
     * Waste only removes and is the way out for expired lots; an adjustment may add or remove.
     */
    public function adjust(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'stock.count', 'erp.stock.adjusted', $data, function (int $command) use ($actor, $data) {
            $valid = Validator::make($data, ['kind' => ['required', Rule::in(['waste', 'adjustment'])], 'direction' => ['required', Rule::in(['in', 'out'])]])->validate();
            $balance = StockBalance::where('establishment_id', $actor->establishment_id)->whereNotNull('lot_id')->with(['product', 'lot', 'location'])
                ->lockForUpdate()->find(is_numeric($data['balance_id'] ?? null) ? (int) $data['balance_id'] : 0);
            if (! $balance) {
                throw ValidationException::withMessages(['balance_id' => 'Escolha o lote e o local a corrigir.']);
            }
            abort_if($valid['kind'] === 'waste' && $valid['direction'] === 'in', 422, 'Um desperdício só retira quantidade.');
            abort_if($valid['direction'] === 'in' && $balance->lot->expired(), 409, 'Não se acrescenta quantidade a um lote vencido.');
            $quantity = StockLedger::quantity($balance->product, $data['quantity'] ?? null);
            $signed = $valid['direction'] === 'out' ? '-'.$quantity : $quantity;
            $this->approval->consume($actor, $command, 'stock_'.$valid['kind'], [
                'product' => $balance->product->code, 'location' => $balance->location->code, 'lot' => $balance->lot->label(),
                'quantity' => $signed, 'balance' => $balance->quantity,
            ], $data, 'stock.adjust.approve');
            $movement = $this->ledger->post($actor, $command, $balance->product, $balance->location_id, $balance->lot, $signed, $valid['kind'], ['reason' => $data['reason']]);

            return ['type' => 'stock_movement', 'id' => $movement->id, 'kind' => $valid['kind'], 'quantity' => $signed, 'lot_id' => $balance->lot_id,
                'cost_cents' => $this->ledger->cost([$movement])];
        });
    }

    /**
     * Stock that exists without a purchase: the opening inventory before stock is switched on, or goods found later.
     * Creates its own lot, with known or provisional cost, under the manager's authorisation.
     */
    public function entry(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'stock.receive', 'erp.stock.entry', $data, function (int $command) use ($actor, $data) {
            $product = StockLedger::product($actor, $data['product_id'] ?? null);
            $location = StockLedger::location($actor, $data['location_id'] ?? null);
            $quantity = StockLedger::quantity($product, $data['quantity'] ?? null);
            $data['lot_code'] = trim((string) ($data['lot_code'] ?? '')) ?: null;
            $data['expires_at'] = trim((string) ($data['expires_at'] ?? '')) ?: null;
            $data['unit_cost'] = is_string($data['unit_cost'] ?? null) ? (str_replace(',', '.', trim($data['unit_cost'])) ?: null) : null;
            $valid = Validator::make($data, [
                'origin' => ['required', Rule::in(['opening', 'found'])],
                'lot_code' => [Rule::requiredIf($product->lot_tracked), 'nullable', 'string', 'max:60'],
                'expires_at' => [Rule::requiredIf($product->expiry_required), 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.LocalDate::today()],
            ], ['expires_at.after_or_equal' => 'Um lote vencido não entra como stock utilizável.'])->validate();
            $cost = $data['unit_cost'] === null ? null : Money::decimal($data['unit_cost'], 'unit_cost', 6, 12);
            $this->approval->consume($actor, $command, 'stock_entry', [
                'origin' => $valid['origin'], 'product' => $product->code, 'location' => $location->code, 'quantity' => $quantity, 'unit_cost' => $cost,
            ], $data, 'stock.adjust.approve');
            $lot = StockLot::create([
                'establishment_id' => $actor->establishment_id, 'product_id' => $product->id, 'lot_code' => $valid['lot_code'] ?? null,
                'expires_at' => $valid['expires_at'] ?? null, 'origin' => $valid['origin'], 'unit_cost' => $cost, 'received_at' => now(), 'created_by' => $actor->id,
            ]);
            $movement = $this->ledger->post($actor, $command, $product, $location->id, $lot, $quantity, $valid['origin'],
                ['source_type' => 'stock_lot', 'source_id' => $lot->id, 'reason' => $data['reason']]);

            return ['type' => 'stock_lot', 'id' => $lot->id, 'movement_id' => $movement->id, 'quantity' => $quantity, 'unit_cost' => $cost, 'provisional' => $cost === null];
        });
    }

    /**
     * Explicit cut-off (ERP-C): from now on the kitchen, the counter and handovers take stock out automatically.
     * Requires the opening inventory first and is never applied to earlier operations.
     */
    public function activate(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'stock.adjust.approve', 'erp.stock.activated', $data, function () use ($actor) {
            $establishment = Establishment::whereKey($actor->establishment_id)->lockForUpdate()->firstOrFail();
            if ($establishment->stock_started_at !== null) {
                abort(409, 'O stock automático já está ativo desde '.$establishment->stock_started_at->timezone('Africa/Maputo')->format('d/m/Y H:i').'.');
            }
            abort_unless(StockMovement::where('establishment_id', $actor->establishment_id)->whereIn('kind', ['opening', 'receipt', 'count_adjustment'])->exists(), 409,
                'Registe primeiro o inventário de abertura (entradas de abertura, receções ou uma contagem aprovada).');
            $establishment->update(['stock_started_at' => now(), 'stock_started_by' => $actor->id]);

            return ['type' => 'establishment', 'id' => $establishment->id, 'stock_started_at' => $establishment->stock_started_at->toIso8601String()];
        });
    }

    /**
     * Regularise an authorised shortage: from usable lots at the same location (the real cost replaces the
     * provisional one), or by an approved adjustment that records a counting/registration error. History stays.
     */
    public function resolveShortage(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'stock.receive', 'erp.stock.shortage_resolved', $data, function (int $command) use ($actor, $data) {
            $case = ShortageCase::where('establishment_id', $actor->establishment_id)->with(['product', 'location'])->lockForUpdate()->findOrFail(is_numeric($data['id'] ?? null) ? (int) $data['id'] : 0);
            ExecuteCommand::version($case, $data);
            abort_unless($case->state === 'open', 409, 'Esta falta já foi regularizada.');
            $valid = Validator::make($data, ['resolution' => ['required', Rule::in(['lot', 'adjustment'])], 'reason' => ['required', 'string', 'min:5', 'max:500']])->validate();
            $meta = ['source_type' => 'shortage_case', 'source_id' => $case->id, 'reason' => $valid['reason']];
            $cost = null;
            if ($valid['resolution'] === 'lot') {
                $plan = $this->ledger->allocate($case->product, $case->location_id, $case->quantity);
                abort_if(BigDecimal::of($plan['missing'])->isPositive(), 409, 'Ainda não há stock utilizável suficiente neste local para regularizar a falta.');
                $out = [];
                foreach ($plan['allocations'] as $part) {
                    $out[] = $this->ledger->post($actor, $command, $case->product, $case->location_id, $part['lot'], '-'.$part['quantity'], 'shortage_regularization', $meta);
                    $this->ledger->post($actor, $command, $case->product, $case->location_id, null, $part['quantity'], 'shortage_regularization', $meta + ['unit_cost' => $part['lot']->unit_cost]);
                }
                $cost = $this->ledger->cost($out);
            } else {
                $this->approval->consume($actor, $command, 'stock_shortage_adjustment', ['product' => $case->product->code, 'location' => $case->location->code, 'quantity' => $case->quantity], $data, 'stock.adjust.approve');
                $this->ledger->post($actor, $command, $case->product, $case->location_id, null, $case->quantity, 'adjustment', $meta + ['unit_cost' => null]);
            }
            $case->update(['state' => 'resolved', 'resolution' => $valid['resolution'], 'resolution_reason' => $valid['reason'], 'resolved_cost_cents' => $cost,
                'resolved_by' => $actor->id, 'resolve_command_id' => $command, 'resolved_at' => now(), 'version' => $case->version + 1]);

            return ['type' => 'shortage_case', 'id' => $case->id, 'resolution' => $valid['resolution'], 'cost_cents' => $cost];
        });
    }
}
