<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ShortageCase;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Support\LocalDate;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class StockController extends Controller
{
    /** Days before expiry when a lot is flagged (ST-07). */
    public const EXPIRY_WARNING_DAYS = 7;

    public function home(Request $request): mixed
    {
        $user = $request->user();

        return redirect()->route(match (true) {
            $user->hasPermission('stock.read') => 'erp.stock',
            $user->can('erp.purchases') => 'erp.purchases',
            $user->can('erp.finance') => 'erp.finance',
            $user->hasPermission('b2b.manage') => 'erp.b2b',
            default => 'erp.customers',
        });
    }

    public function stock(Request $request): mixed
    {
        $establishment = $request->user()->establishment_id;
        $filters = $request->validate([
            'location_id' => ['nullable', 'integer'], 'product_id' => ['nullable', 'integer'], 'alert' => ['nullable', Rule::in(['expired', 'expiring'])],
        ]);
        $query = StockBalance::where('stock_balances.establishment_id', $establishment)->where('stock_balances.quantity', '<>', 0)
            ->when($filters['location_id'] ?? null, fn ($q, $id) => $q->where('stock_balances.location_id', $id))
            ->when($filters['product_id'] ?? null, fn ($q, $id) => $q->where('stock_balances.product_id', $id))
            ->when($filters['alert'] ?? null, fn ($q, $alert) => $q->whereHas('lot', fn ($lot) => $alert === 'expired'
                ? $lot->where('expires_at', '<', LocalDate::today())
                : $lot->whereBetween('expires_at', [LocalDate::today(), LocalDate::addDays(self::EXPIRY_WARNING_DAYS)])));
        $all = (clone $query)->with('lot')->get();
        $totals = ['value_cents' => 0, 'provisional_rows' => 0, 'expired_rows' => 0];
        foreach ($all as $balance) {
            if ($balance->lot?->unit_cost !== null && BigDecimal::of($balance->quantity)->isPositive()) {
                $totals['value_cents'] += Money::line($balance->quantity, $balance->lot->unit_cost);
            } else {
                $totals['provisional_rows']++;
            }
            $totals['expired_rows'] += $balance->lot?->expired() ? 1 : 0;
        }
        $balances = $query->with(['product', 'location', 'lot.supplier'])
            ->join('products', 'products.id', '=', 'stock_balances.product_id')->orderBy('products.name')
            ->orderBy('stock_balances.location_id')->orderBy('stock_balances.lot_id')->select('stock_balances.*')->paginate(50)->withQueryString();
        $products = Product::where('establishment_id', $establishment)->where('stock_tracked', true)->orderBy('name')->get();
        $locations = StockLocation::where('establishment_id', $establishment)->where('active', true)->orderBy('name')->get();
        $adjustable = StockBalance::where('establishment_id', $establishment)->whereNotNull('lot_id')->where('quantity', '>', 0)
            ->with(['product', 'location', 'lot'])->get()->sortBy(fn ($b) => $b->product->name.$b->location->name.$b->lot_id);
        $shortages = ShortageCase::where('establishment_id', $establishment)->where('state', 'open')->with(['product', 'location'])->orderBy('id')->get();

        return view('erp.stock', compact('balances', 'totals', 'products', 'locations', 'adjustable', 'shortages', 'filters'));
    }

    public function movements(Request $request): mixed
    {
        $establishment = $request->user()->establishment_id;
        $filters = $request->validate([
            'location_id' => ['nullable', 'integer'], 'product_id' => ['nullable', 'integer'], 'kind' => ['nullable', Rule::in(array_keys(StockMovement::KINDS))],
        ]);
        $movements = StockMovement::where('establishment_id', $establishment)
            ->when($filters['location_id'] ?? null, fn ($q, $id) => $q->where('location_id', $id))
            ->when($filters['product_id'] ?? null, fn ($q, $id) => $q->where('product_id', $id))
            ->when($filters['kind'] ?? null, fn ($q, $kind) => $q->where('kind', $kind))
            ->with(['product', 'location', 'lot', 'actor'])->orderByDesc('id')->paginate(50)->withQueryString();
        $products = Product::where('establishment_id', $establishment)->where('stock_tracked', true)->orderBy('name')->get();
        $locations = StockLocation::where('establishment_id', $establishment)->orderBy('name')->get();

        return view('erp.movements', compact('movements', 'products', 'locations', 'filters'));
    }

    public function counts(Request $request): mixed
    {
        $establishment = $request->user()->establishment_id;
        $counts = StockCount::where('establishment_id', $establishment)->with(['location', 'product'])->orderByDesc('id')->paginate(30);
        $locations = StockLocation::where('establishment_id', $establishment)->where('active', true)->orderBy('name')->get();
        $products = Product::where('establishment_id', $establishment)->where('stock_tracked', true)->orderBy('name')->get();

        return view('erp.counts', compact('counts', 'locations', 'products'));
    }

    public function count(Request $request, int $id): mixed
    {
        $count = StockCount::where('establishment_id', $request->user()->establishment_id)->with(['location', 'product', 'lines.product', 'lines.lot'])->findOrFail($id);
        // The counter never sees the expected quantities; they appear to the approver after submission.
        $reveal = $request->user()->hasPermission('stock.adjust.approve') && in_array($count->state, ['submitted', 'approved'], true);

        return view('erp.count', compact('count', 'reveal'));
    }
}
