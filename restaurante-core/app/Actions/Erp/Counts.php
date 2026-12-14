<?php

namespace App\Actions\Erp;

use App\Actions\Pos\ExecuteCommand;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Physical count (ST-10, ERP-05): the scope freezes at the cut-off, the counter enters quantities without seeing
 * the expected ones, and only the manager's approval turns differences into count adjustments (TS-41).
 */
final class Counts
{
    public function __construct(private ExecuteCommand $commands, private StockLedger $ledger) {}

    public function start(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'stock.count', 'erp.count.started', $data, function () use ($actor, $data) {
            $location = StockLedger::location($actor, $data['location_id'] ?? null);
            $product = blank($data['product_id'] ?? null) ? null : StockLedger::product($actor, $data['product_id']);
            abort_if(StockCount::where('location_id', $location->id)->whereIn('state', ['counting', 'submitted'])->exists(), 409, 'Já existe uma contagem em curso neste local.');
            $balances = StockBalance::where('location_id', $location->id)->whereNotNull('lot_id')->where('quantity', '>', 0)
                ->when($product, fn ($q) => $q->where('product_id', $product->id))->lockForUpdate()->get();
            abort_if($balances->isEmpty(), 409, 'Não há lotes com quantidade neste âmbito para contar.');
            $count = StockCount::create([
                'establishment_id' => $actor->establishment_id, 'location_id' => $location->id, 'product_id' => $product?->id,
                'cutoff_at' => now(), 'created_by' => $actor->id,
            ]);
            foreach ($balances as $balance) {
                StockCountLine::create([
                    'establishment_id' => $actor->establishment_id, 'stock_count_id' => $count->id, 'product_id' => $balance->product_id,
                    'lot_id' => $balance->lot_id, 'expected' => $balance->quantity,
                ]);
            }

            return ['type' => 'stock_count', 'id' => $count->id, 'location' => $location->code, 'product_id' => $product?->id, 'lines' => $balances->count()];
        });
    }

    /** Enter every counted quantity (zero when nothing was found) and submit for approval. */
    public function submit(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'stock.count', 'erp.count.submitted', $data, function () use ($actor, $data) {
            $count = $this->count($actor, $data, 'counting');
            $errors = [];
            $lines = $count->lines()->with('product')->get();
            foreach ($lines as $line) {
                try {
                    $line->counted = StockLedger::quantity($line->product, $data['counted'][$line->id] ?? null, "counted.{$line->id}", true);
                } catch (ValidationException $e) {
                    $errors += $e->errors();
                }
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
            $lines->each->save();
            $count->update(['state' => 'submitted', 'submitted_by' => $actor->id, 'submitted_at' => now(), 'version' => $count->version + 1]);

            return ['type' => 'stock_count', 'id' => $count->id, 'state' => 'submitted', 'counted' => $lines->pluck('counted', 'lot_id')->all()];
        });
    }

    /** Manager decision: approve the differences as adjustments, send back for recount, or cancel without changes. */
    public function resolve(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'stock.adjust.approve', 'erp.count.resolved', $data, function (int $command) use ($actor, $data) {
            $valid = Validator::make($data, ['decision' => ['required', 'in:approve,recount,cancel'], 'reason' => ['required', 'string', 'min:5', 'max:500']])->validate();
            $count = $this->count($actor, $data, $valid['decision'] === 'cancel' ? null : 'submitted');
            $adjustments = [];
            if ($valid['decision'] === 'approve') {
                foreach ($count->lines()->with(['product', 'lot'])->get() as $line) {
                    $difference = BigDecimal::of($line->counted)->minus($line->expected);
                    if (! $difference->isZero()) {
                        $movement = $this->ledger->post($actor, $command, $line->product, $count->location_id, $line->lot, (string) $difference->toScale(6), 'count_adjustment',
                            ['source_type' => 'stock_count', 'source_id' => $count->id, 'reason' => $valid['reason'], 'count_id' => $count->id]);
                        $adjustments[] = ['lot_id' => $line->lot_id, 'quantity' => $movement->quantity];
                    }
                }
            }
            if ($valid['decision'] === 'recount') {
                $count->lines()->update(['counted' => null]);
            }
            $state = ['approve' => 'approved', 'recount' => 'counting', 'cancel' => 'cancelled'][$valid['decision']];
            $count->update(['state' => $state, 'version' => $count->version + 1, 'resolution_reason' => $valid['reason']]
                + ($valid['decision'] === 'recount' ? ['recounts' => $count->recounts + 1, 'submitted_by' => null, 'submitted_at' => null] : ['resolved_by' => $actor->id, 'resolved_at' => now()]));

            return ['type' => 'stock_count', 'id' => $count->id, 'state' => $state, 'adjustments' => $adjustments];
        });
    }

    private function count(User $actor, array $data, ?string $state): StockCount
    {
        $count = StockCount::where('establishment_id', $actor->establishment_id)->lockForUpdate()->findOrFail(is_numeric($data['id'] ?? null) ? (int) $data['id'] : 0);
        ExecuteCommand::version($count, $data);
        abort_unless($state ? $count->state === $state : in_array($count->state, ['counting', 'submitted'], true), 409, 'A contagem mudou de estado. Atualize a página.');

        return $count;
    }
}
