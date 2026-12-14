<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockLocation;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PurchaseController extends Controller
{
    public function index(Request $request): mixed
    {
        $filters = $request->validate(['state' => ['nullable', Rule::in(array_keys(PurchaseOrder::STATES))]]);
        $purchases = PurchaseOrder::where('establishment_id', $request->user()->establishment_id)
            ->when($filters['state'] ?? null, fn ($q, $state) => $q->where('state', $state))
            ->with(['supplier', 'location'])->orderByDesc('id')->paginate(30)->withQueryString();

        return view('erp.purchases', compact('purchases', 'filters'));
    }

    public function create(Request $request): mixed
    {
        return view('erp.purchase-create', $this->formData($request) + ['purchase' => null]);
    }

    public function show(Request $request, int $id): mixed
    {
        $purchase = PurchaseOrder::where('establishment_id', $request->user()->establishment_id)
            ->with(['supplier', 'location', 'lines.product', 'allLines.product', 'receipts.lines', 'receipts.receiver'])->findOrFail($id);

        return view('erp.purchase', $this->formData($request) + compact('purchase'));
    }

    public function suppliers(Request $request): mixed
    {
        $suppliers = Supplier::where('establishment_id', $request->user()->establishment_id)->orderBy('name')->paginate(50);
        $editing = $request->integer('edit') ? Supplier::where('establishment_id', $request->user()->establishment_id)->find($request->integer('edit')) : null;

        return view('erp.suppliers', compact('suppliers', 'editing'));
    }

    private function formData(Request $request): array
    {
        $establishment = $request->user()->establishment_id;

        return [
            'suppliers' => Supplier::where('establishment_id', $establishment)->where('active', true)->orderBy('name')->get(),
            'locations' => StockLocation::where('establishment_id', $establishment)->where('active', true)->orderBy('name')->get(),
            'products' => Product::where('establishment_id', $establishment)->where('stock_tracked', true)->where('active', true)->orderBy('name')->get(),
        ];
    }
}
