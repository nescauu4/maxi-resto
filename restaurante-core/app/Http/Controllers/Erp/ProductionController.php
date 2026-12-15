<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\RecipeVersion;
use App\Models\StockIssue;
use App\Models\StockLocation;
use Illuminate\Http\Request;

/** Recipes (ST-03) and production for stock (ST-05) pages. Writes go through the ERP command controller. */
final class ProductionController extends Controller
{
    public function recipes(Request $request): mixed
    {
        $establishment = $request->user()->establishment_id;
        $products = Product::where('establishment_id', $establishment)->where(fn ($q) => $q->where('pos_enabled', true)->orWhere('stock_tracked', true))
            ->with(['activeRecipe', 'stockLocation'])->orderBy('name')->paginate(50);
        $drafts = RecipeVersion::where('establishment_id', $establishment)->where('state', 'draft')->pluck('product_id')->flip();

        return view('erp.recipes', compact('products', 'drafts'));
    }

    public function recipe(Request $request, int $product): mixed
    {
        $establishment = $request->user()->establishment_id;
        $product = Product::where('establishment_id', $establishment)->with('stockLocation')->findOrFail($product);
        $versions = RecipeVersion::where('product_id', $product->id)->with(['components.product', 'activatedBy'])->orderByDesc('number')->get();
        $ingredients = Product::where('establishment_id', $establishment)->where('stock_tracked', true)->whereKeyNot($product->id)->orderBy('name')->get();
        $used = StockIssue::whereIn('recipe_version_id', $versions->pluck('id'))->selectRaw('recipe_version_id, count(distinct source_type, source_id) as uses')
            ->groupBy('recipe_version_id')->pluck('uses', 'recipe_version_id');

        return view('erp.recipe', compact('product', 'versions', 'ingredients', 'used'));
    }

    public function orders(Request $request): mixed
    {
        $establishment = $request->user()->establishment_id;
        $orders = ProductionOrder::where('establishment_id', $establishment)->with(['product', 'location'])->orderByRaw("state IN ('completed', 'cancelled')")->orderByDesc('id')->paginate(30);
        $products = Product::where('establishment_id', $establishment)->where('stock_tracked', true)->whereHas('activeRecipe')->orderBy('name')->get();
        $locations = StockLocation::where('establishment_id', $establishment)->where('active', true)->orderBy('name')->get();

        return view('erp.production', compact('orders', 'products', 'locations'));
    }

    public function order(Request $request, int $id): mixed
    {
        $order = ProductionOrder::where('establishment_id', $request->user()->establishment_id)->with(['product', 'location', 'recipe.components.product', 'batches.lot'])->findOrFail($id);
        $issues = StockIssue::where('source_type', 'production_batch')->whereIn('source_id', $order->batches->pluck('id'))->with('product')->orderBy('id')->get()->groupBy('source_id');

        return view('erp.production-order', compact('order', 'issues'));
    }
}
