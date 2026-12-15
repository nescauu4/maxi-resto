<?php

namespace App\Actions\Erp;

use App\Actions\Pos\ManagerApproval;
use App\Models\Establishment;
use App\Models\Product;
use App\Models\RecipeVersion;
use App\Models\ServiceAccount;
use App\Models\StockIssue;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Stock exits caused by operations (ERP-C). A product with an active recipe and no stock of its own consumes its
 * ingredients when preparation is confirmed (PR-06, RN-10); a stock-tracked product (drink, resale, produced for
 * stock) leaves as itself when handed to the customer (CT-02). Nothing is posted before the explicit cut-off.
 *
 * @phpstan-type Need array{source_type: string, source_id: int, purpose: string, product: Product, recipe_version_id: ?int, location_id: int, basis: string, quantity: string}
 */
final class Consumption
{
    public function __construct(private StockLedger $ledger, private ManagerApproval $approval) {}

    /** Automatic exits start at the cut-off chosen after the opening inventory; never retroactively. */
    public static function active(User $actor): bool
    {
        $started = Establishment::whereKey($actor->establishment_id)->value('stock_started_at');

        return $started !== null && now()->gte($started);
    }

    /**
     * Ingredient quantities for an amount of a product: gross per yield × amount / yield, six decimals; ingredients
     * counted in units are rounded up to whole units.
     *
     * @return list<array{product: Product, quantity: string}>
     */
    public function ingredients(RecipeVersion $recipe, string $quantity): array
    {
        $lines = [];
        foreach ($recipe->components()->with('product')->get() as $component) {
            $needed = $component->gross()->multipliedBy($quantity)->dividedBy($recipe->yield_quantity, 6, RoundingMode::HalfUp);
            if ($component->product->base_unit === 'un') {
                $needed = $needed->toScale(0, RoundingMode::Ceiling)->toScale(6);
            }
            if ($needed->isPositive()) {
                $lines[] = ['product' => $component->product, 'quantity' => (string) $needed];
            }
        }

        return $lines;
    }

    /**
     * What leaves stock when an amount of a product is prepared or handed over.
     *
     * @param  'prepare'|'dispatch'|'counter'  $moment  prepare: kitchen confirmation (ingredients only); dispatch: handed over (finished goods only); counter: both at once
     * @return list<Need>
     */
    public function needs(Product $product, string $quantity, string $sourceType, int $sourceId, string $moment): array
    {
        if ($product->stock_tracked && $moment !== 'prepare') {
            return [$this->need($sourceType, $sourceId, 'finished', $product, null, $this->location($product), $quantity, $quantity)];
        }
        $recipe = $product->stock_tracked || $moment === 'dispatch' ? null : $product->activeRecipe()->first();
        if (! $recipe) {
            return [];
        }
        $location = $this->location($product);

        return array_map(fn ($line) => $this->need($sourceType, $sourceId, 'ingredient', $line['product'], $recipe->id, $location, $quantity, $line['quantity']),
            $this->ingredients($recipe, $quantity));
    }

    /** @return Need */
    public function need(string $sourceType, int $sourceId, string $purpose, Product $product, ?int $recipeId, int $locationId, string $basis, string $quantity): array
    {
        return ['source_type' => $sourceType, 'source_id' => $sourceId, 'purpose' => $purpose, 'product' => $product,
            'recipe_version_id' => $recipeId, 'location_id' => $locationId, 'basis' => $basis, 'quantity' => $quantity];
    }

    /**
     * Post all needs of one command. If usable stock is short, the whole operation stops unless the manager authorises
     * the shortage in the same request (ST-06, AC-14): then the gap goes to the exception balance with provisional cost.
     *
     * @param  list<Need>  $needs
     * @return array{cost_cents: int, provisional: bool, issues: list<int>}
     */
    public function issue(User $actor, int $command, array $needs, array $data, string $label): array
    {
        $result = ['cost_cents' => 0, 'provisional' => false, 'issues' => []];
        if ($needs === []) {
            return $result;
        }
        $missing = [];
        foreach (collect($needs)->groupBy(fn ($need) => $need['product']->id.'@'.$need['location_id']) as $group) {
            $first = $group->first();
            $wanted = $group->reduce(fn (BigDecimal $sum, $need) => $sum->plus($need['quantity']), BigDecimal::zero());
            $usable = $this->ledger->usable($first['product'], $first['location_id'])->reduce(fn (BigDecimal $sum, $balance) => $sum->plus($balance->quantity), BigDecimal::zero());
            if ($wanted->isGreaterThan($usable)) {
                $missing[] = ['product' => $first['product']->code, 'location_id' => $first['location_id'], 'missing' => (string) $wanted->minus($usable),
                    'text' => $first['product']->name.': faltam '.Money::quantityDisplay((string) $wanted->minus($usable)).' '.$first['product']->base_unit];
            }
        }
        $authorised = false;
        if ($missing) {
            abort_if(blank($data['manager_username'] ?? null), 409, 'Stock insuficiente — '.implode('; ', array_column($missing, 'text')).'. Registar a falta exige autorização do gerente.');
            $this->approval->consume($actor, $command, 'stock_shortage', ['source' => $label, 'missing' => array_map(fn ($m) => array_diff_key($m, ['text' => 1]), $missing)], $data, 'stock.shortage.approve');
            $authorised = true;
        }
        foreach ($needs as $need) {
            $issue = StockIssue::create([
                'establishment_id' => $actor->establishment_id, 'source_type' => $need['source_type'], 'source_id' => $need['source_id'],
                'purpose' => $need['purpose'], 'product_id' => $need['product']->id, 'recipe_version_id' => $need['recipe_version_id'],
                'location_id' => $need['location_id'], 'basis_quantity' => $need['basis'], 'quantity' => $need['quantity'], 'command_id' => $command, 'created_at' => now(),
            ]);
            $posted = $this->ledger->issue($actor, $command, $need['product'], $need['location_id'], $need['quantity'],
                $need['purpose'] === 'finished' ? 'dispatch' : 'consumption', mb_substr($label, 0, 80), $authorised, ['source_type' => 'stock_issue', 'source_id' => $issue->id]);
            $issue->update(['cost_cents' => $posted['cost_cents'], 'provisional' => $posted['provisional']]);
            $result['cost_cents'] += $posted['cost_cents'];
            $result['provisional'] = $result['provisional'] || $posted['provisional'];
            $result['issues'][] = $issue->id;
        }

        return $result;
    }

    /**
     * Handing an account over (table closed, takeaway picked up, delivery dispatched): every item is final by then.
     * Stock products leave as themselves for the quantity served; recipe products that never went to the kitchen
     * consume their ingredients now. Portions consumed by the kitchen are not consumed again (RN-10).
     *
     * @return ?array{cost_cents: int, provisional: bool, issues: list<int>}
     */
    public function handOver(User $actor, int $command, ServiceAccount $account, array $data): ?array
    {
        if (! self::active($actor)) {
            return null;
        }
        $needs = [];
        foreach ($account->items()->whereNotNull('product_id')->with('product')->get() as $item) {
            $served = $item->product->stock_tracked
                ? BigDecimal::of($item->quantity)->minus($item->cancelled_quantity)->minus($item->transferred_quantity)
                : $item->unsent();
            if ($served->isPositive()) {
                array_push($needs, ...$this->needs($item->product, (string) $served, 'service_item', $item->id, $item->product->stock_tracked ? 'dispatch' : 'prepare'));
            }
        }

        return $this->issue($actor, $command, $needs, $data, $account->label());
    }

    /**
     * Return intact goods of a source to the lots they left, in proportion to the cancelled share of the source
     * (PR-06: «Ainda não usado» after the exit). The part that came from an authorised shortage is not returned
     * here: it is settled through the shortage case.
     */
    public function reverseShare(User $actor, int $command, string $sourceType, int $sourceId, string $portion, string $reason): string
    {
        $total = BigDecimal::zero();
        foreach (StockIssue::where('source_type', $sourceType)->where('source_id', $sourceId)->with('product')->lockForUpdate()->get() as $issue) {
            $share = BigDecimal::of($issue->quantity)->multipliedBy($portion)->dividedBy($issue->basis_quantity, 6, RoundingMode::Down);
            $total = $total->plus($this->reverse($actor, $command, $issue, (string) $share, $reason));
        }

        return (string) $total;
    }

    private function reverse(User $actor, int $command, StockIssue $issue, string $quantity, string $reason): string
    {
        $left = BigDecimal::min(BigDecimal::of($quantity), BigDecimal::of($issue->quantity)->minus($issue->reversed_quantity));
        $done = BigDecimal::zero();
        $movements = StockMovement::where('source_type', 'stock_issue')->where('source_id', $issue->id)->whereNotNull('lot_id')->with('lot')->orderByDesc('id')->get();
        foreach ($movements->groupBy('lot_id') as $lotMovements) {
            if (! $left->isPositive()) {
                break;
            }
            $available = $lotMovements->reduce(fn (BigDecimal $sum, $m) => $sum->minus($m->quantity), BigDecimal::zero());
            $take = BigDecimal::min($left, $available);
            if ($available->isPositive() && $take->isPositive()) {
                $this->ledger->post($actor, $command, $issue->product, $issue->location_id, $lotMovements->first()->lot, (string) $take->toScale(6), 'reversal',
                    ['source_type' => 'stock_issue', 'source_id' => $issue->id, 'reason' => $reason]);
                $left = $left->minus($take);
                $done = $done->plus($take);
            }
        }
        if ($done->isPositive()) {
            $issue->update(['reversed_quantity' => (string) BigDecimal::of($issue->reversed_quantity)->plus($done)->toScale(6)]);
        }

        return (string) $done;
    }

    private function location(Product $product): int
    {
        abort_unless($product->stock_location_id, 409, 'Defina no catálogo o local de stock de onde sai «'.$product->name.'».');

        return $product->stock_location_id;
    }
}
