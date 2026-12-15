<?php

namespace App\Http\Controllers\Pos;

use App\Actions\Pos\Catalog;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ReceivingAccount;
use App\Models\StockLocation;
use Illuminate\Http\Request;

final class CatalogController extends Controller
{
    public function index(Request $request): mixed
    {
        $categories = Category::where('establishment_id', $request->user()->establishment_id)->orderBy('name')->get();
        $products = Product::where('establishment_id', $request->user()->establishment_id)->with('category')->orderBy('name')->paginate(20);
        $prices = $products->getCollection()->mapWithKeys(fn ($p) => [$p->id => Catalog::currentPrice($p)]);
        $accounts = ReceivingAccount::where('establishment_id', $request->user()->establishment_id)->get();

        $stockLocations = StockLocation::where('establishment_id', $request->user()->establishment_id)->where('active', true)->orderBy('name')->get();

        return view('pos.catalog', compact('categories', 'products', 'prices', 'accounts', 'stockLocations'));
    }

    public function edit(Request $request, int $id): mixed
    {
        $product = Product::where('establishment_id', $request->user()->establishment_id)->findOrFail($id);
        $categories = Category::where('establishment_id', $request->user()->establishment_id)->where('active', true)->orderBy('name')->get();
        $price = Catalog::currentPrice($product);

        $stockLocations = StockLocation::where('establishment_id', $request->user()->establishment_id)->where('active', true)->orderBy('name')->get();

        return view('pos.product', compact('product', 'categories', 'price', 'stockLocations'));
    }

    public function save(Request $request, string $operation, Catalog $catalog): mixed
    {
        abort_unless(in_array($operation, ['category', 'product', 'price', 'account'], true), 404);
        $request->validate(['current_password' => ['required', 'current_password']]);
        $result = $catalog->$operation($request->user(), $request->except(['_token', 'current_password']));
        if ($request->expectsJson()) {
            return response()->json($result);
        }

        return redirect()->route('pos.catalog')->with('status', 'Catálogo atualizado.');
    }
}
