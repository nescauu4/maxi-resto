<?php

namespace App\Actions\Erp;

use App\Models\Product;
use App\Models\ShortageCase;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\StockLocation;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\LocalDate;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The only writer of stock movements and balances (ERP-04). Callers run inside ExecuteCommand, which holds the
 * establishment lock, so balance rows are always read and changed in a serialised transaction.
 */
final class StockLedger
{
    /**
     * Post one signed movement and move its balance. A lot never drops below zero; the lot-less exception balance
     * only holds authorised shortages and never becomes positive.
     *
     * @param  array{source_type?: string, source_id?: int, reason?: string, unit_cost?: ?string, count_id?: int}  $meta
     */
    public function post(User $actor, int $command, Product $product, int $locationId, ?StockLot $lot, string $quantity, string $kind, array $meta = []): StockMovement
    {
        $this->assertNotFrozen($locationId, $product, $meta['count_id'] ?? null);
        $balance = $this->balance($product, $locationId, $lot);
        $after = BigDecimal::of($balance->quantity)->plus($quantity);
        if ($lot && $after->isNegative()) {
            abort(409, 'Quantidade insuficiente no lote '.$lot->label().'.');
        }
        abort_if(! $lot && $after->isPositive(), 409, 'A regularização excede a falta registada.');
        $balance->update(['quantity' => (string) $after->toScale(6), 'version' => $balance->version + 1, 'updated_at' => now()]);
        $cost = array_key_exists('unit_cost', $meta) ? $meta['unit_cost'] : $lot?->unit_cost;

        return StockMovement::create([
            'establishment_id' => $actor->establishment_id, 'product_id' => $product->id, 'location_id' => $locationId,
            'lot_id' => $lot?->id, 'quantity' => $quantity, 'unit_cost' => $cost, 'cost_status' => $cost === null ? 'provisional' : 'known',
            'kind' => $kind, 'source_type' => $meta['source_type'] ?? null, 'source_id' => $meta['source_id'] ?? null,
            'reason' => $meta['reason'] ?? null, 'actor_id' => $actor->id, 'command_id' => $command, 'created_at' => now(),
        ]);
    }

    /**
     * Usable quantity by lot at a location, earliest expiry first, then lots without expiry; ties by receipt (PR-07).
     * Expired lots are never offered (RN-12).
     *
     * @return Collection<int, StockBalance>
     */
    public function usable(Product $product, int $locationId): Collection
    {
        return StockBalance::query()->select('stock_balances.*')
            ->join('stock_lots', 'stock_lots.id', '=', 'stock_balances.lot_id')
            ->where('stock_balances.product_id', $product->id)->where('stock_balances.location_id', $locationId)
            ->where('stock_balances.quantity', '>', 0)
            ->where(fn ($q) => $q->whereNull('stock_lots.expires_at')->orWhere('stock_lots.expires_at', '>=', LocalDate::today()))
            ->orderByRaw('stock_lots.expires_at IS NULL')->orderBy('stock_lots.expires_at')->orderBy('stock_lots.received_at')->orderBy('stock_lots.id')
            ->lockForUpdate()->with('lot')->get();
    }

    /**
     * Split a quantity over usable lots (FEFO).
     *
     * @return array{allocations: list<array{lot: StockLot, quantity: string}>, missing: string}
     */
    public function allocate(Product $product, int $locationId, string $quantity): array
    {
        $left = BigDecimal::of($quantity);
        $allocations = [];
        foreach ($this->usable($product, $locationId) as $balance) {
            if (! $left->isPositive()) {
                break;
            }
            $take = BigDecimal::of($balance->quantity)->isLessThan($left) ? BigDecimal::of($balance->quantity) : $left;
            $allocations[] = ['lot' => $balance->lot, 'quantity' => (string) $take->toScale(6)];
            $left = $left->minus($take);
        }

        return ['allocations' => $allocations, 'missing' => (string) $left->toScale(6)];
    }

    /**
     * Take a quantity out of a location by FEFO lots. Without enough usable stock the exit is refused unless the
     * shortage was authorised; then the remainder goes to the exception balance with provisional cost and a
     * shortage case, never to an invented lot (PR-07, TS-38, TS-39). Used by consumption (ERP-C).
     *
     * @return array{movements: list<StockMovement>, cost_cents: int, provisional: bool, shortage_id: ?int}
     */
    public function issue(User $actor, int $command, Product $product, int $locationId, string $quantity, string $kind, string $source, bool $shortageAuthorised, array $meta = []): array
    {
        $plan = $this->allocate($product, $locationId, $quantity);
        $missing = BigDecimal::of($plan['missing']);
        abort_if($missing->isPositive() && ! $shortageAuthorised, 409, 'Faltam '.Money::quantityDisplay($plan['missing']).' '.$product->base_unit.' de '.$product->name.'. Registar a falta exige autorização do gerente.');
        $movements = [];
        foreach ($plan['allocations'] as $part) {
            $movements[] = $this->post($actor, $command, $product, $locationId, $part['lot'], '-'.$part['quantity'], $kind, $meta);
        }
        $shortage = null;
        if ($missing->isPositive()) {
            $shortage = ShortageCase::create([
                'establishment_id' => $actor->establishment_id, 'product_id' => $product->id, 'location_id' => $locationId,
                'quantity' => $plan['missing'], 'source' => $source, 'command_id' => $command, 'created_at' => now(),
            ]);
            $movements[] = $this->post($actor, $command, $product, $locationId, null, '-'.$plan['missing'], 'shortage',
                ['source_type' => 'shortage_case', 'source_id' => $shortage->id, 'unit_cost' => null] + $meta);
        }

        return ['movements' => $movements, 'cost_cents' => $this->cost($movements), 'provisional' => $shortage !== null, 'shortage_id' => $shortage?->id];
    }

    /** Known cost of outgoing movements: quantity × unit cost of each lot (PR-08). */
    public function cost(iterable $movements): int
    {
        $total = 0;
        foreach ($movements as $movement) {
            if ($movement->unit_cost !== null) {
                $total += Money::line(BigDecimal::of($movement->quantity)->abs()->toScale(6), $movement->unit_cost);
            }
        }

        return $total;
    }

    /** Validated quantity in the product's base unit: six decimals, whole for "un". */
    public static function quantity(Product $product, mixed $value, string $field = 'quantity', bool $allowZero = false): string
    {
        $quantity = Money::decimal(is_string($value) ? str_replace(',', '.', trim($value)) : $value, $field, 6, 9);
        if (! $allowZero && BigDecimal::of($quantity)->isZero()) {
            throw ValidationException::withMessages([$field => 'Indique uma quantidade positiva.']);
        }
        if ($product->base_unit === 'un' && trim(explode('.', $quantity)[1], '0') !== '') {
            throw ValidationException::withMessages([$field => 'Produtos por unidade exigem quantidade inteira.']);
        }

        return $quantity;
    }

    public static function product(User $actor, mixed $id, string $field = 'product_id'): Product
    {
        $product = Product::where('establishment_id', $actor->establishment_id)->where('stock_tracked', true)->find(is_numeric($id) ? (int) $id : 0);
        if (! $product) {
            throw ValidationException::withMessages([$field => 'Escolha um produto com controlo de stock.']);
        }

        return $product;
    }

    public static function location(User $actor, mixed $id, string $field = 'location_id'): StockLocation
    {
        $location = StockLocation::where('establishment_id', $actor->establishment_id)->where('active', true)->find(is_numeric($id) ? (int) $id : 0);
        if (! $location) {
            throw ValidationException::withMessages([$field => 'Escolha um local de stock ativo.']);
        }

        return $location;
    }

    private function balance(Product $product, int $locationId, ?StockLot $lot): StockBalance
    {
        $find = fn () => StockBalance::where('product_id', $product->id)->where('location_id', $locationId)
            ->where('lot_key', $lot?->id ?? 0)->lockForUpdate()->first();

        return $find() ?? StockBalance::create([
            'establishment_id' => $product->establishment_id, 'product_id' => $product->id,
            'location_id' => $locationId, 'lot_id' => $lot?->id, 'quantity' => '0', 'updated_at' => now(),
        ]);
    }

    /** Movements in the scope of an open count wait for it, so the count compares against a stable cut-off. */
    private function assertNotFrozen(int $locationId, Product $product, ?int $countId): void
    {
        $count = StockCount::where('location_id', $locationId)->whereIn('state', ['counting', 'submitted'])
            ->where(fn ($q) => $q->whereNull('product_id')->orWhere('product_id', $product->id))
            ->when($countId, fn ($q) => $q->whereKeyNot($countId))->first();
        abort_if($count, 409, 'O local '.$count?->location->name.' está em contagem. Aguarde a aprovação ou o cancelamento da contagem.');
    }
}
