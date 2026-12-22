<?php

namespace App\Http\Controllers\Pos;

use App\Actions\Pos\Catalog;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ReceivingAccount;
use App\Models\StockLocation;
use App\Models\TaxRate;
use Illuminate\Http\Request;

final class CatalogController extends Controller
{
    public function index(Request $request): mixed
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:120'], 'category' => ['nullable', 'integer'], 'state' => ['nullable', 'in:on,off'], 'unit' => ['nullable', 'in:un,kg,L']]);
        $categories = Category::where('establishment_id', $request->user()->establishment_id)->orderBy('name')->get();
        $products = Product::where('establishment_id', $request->user()->establishment_id)->with('category')
            ->when($filters['q'] ?? null, fn ($query, $text) => $query->where(fn ($q) => $q->where('name', 'like', '%'.$text.'%')->orWhere('code', 'like', '%'.$text.'%')))
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->where('category_id', $category))
            ->when($filters['unit'] ?? null, fn ($query, $unit) => $query->where('base_unit', $unit))
            ->when($filters['state'] ?? null, fn ($query, $state) => $state === 'on'
                ? $query->where('active', true)->where('pos_enabled', true)
                : $query->where(fn ($q) => $q->where('active', false)->orWhere('pos_enabled', false)))
            ->orderBy('name')->paginate(20)->withQueryString();
        $prices = $products->getCollection()->mapWithKeys(fn ($p) => [$p->id => Catalog::currentPrice($p)]);
        $accounts = ReceivingAccount::where('establishment_id', $request->user()->establishment_id)->get();

        $stockLocations = StockLocation::where('establishment_id', $request->user()->establishment_id)->where('active', true)->orderBy('name')->get();

        $taxRates = TaxRate::where('establishment_id', $request->user()->establishment_id)->where('active', true)->orderByDesc('rate_bp')->get();

        return view('pos.catalog', compact('taxRates', 'categories', 'products', 'prices', 'accounts', 'stockLocations', 'filters'));
    }

    public function edit(Request $request, int $id): mixed
    {
        $product = Product::where('establishment_id', $request->user()->establishment_id)->findOrFail($id);
        $categories = Category::where('establishment_id', $request->user()->establishment_id)->where('active', true)->orderBy('name')->get();
        $price = Catalog::currentPrice($product);

        $stockLocations = StockLocation::where('establishment_id', $request->user()->establishment_id)->where('active', true)->orderBy('name')->get();

        $taxRates = TaxRate::where('establishment_id', $request->user()->establishment_id)->where('active', true)->orderByDesc('rate_bp')->get();

        return view('pos.product', compact('taxRates', 'product', 'categories', 'price', 'stockLocations'));
    }

    public function save(Request $request, string $operation, Catalog $catalog): mixed
    {
        abort_unless(in_array($operation, ['category', 'stations', 'product', 'price', 'account'], true), 404);
        $request->validate(['current_password' => ['required', 'current_password']]);
        $result = $catalog->$operation($request->user(), $request->except(['_token', 'current_password']));
        if ($request->expectsJson()) {
            return response()->json($result);
        }

        return redirect()->route('pos.catalog')->with('status', 'Catálogo atualizado.');
    }
}
