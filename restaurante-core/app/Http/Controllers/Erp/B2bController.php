<?php

namespace App\Http\Controllers\Erp;

use App\Actions\Erp\Credit;
use App\Http\Controllers\Controller;
use App\Models\B2bOrder;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\Sale;
use App\Models\StockLocation;
use Illuminate\Http\Request;

/** Customers, quotations and B2B orders (ERP-08). Writes go through the ERP command controller. */
final class B2bController extends Controller
{
    public function __construct(private Credit $credit) {}

    public function customers(Request $request): mixed
    {
        $customers = Customer::where('establishment_id', $request->user()->establishment_id)->orderBy('name')->paginate(50);

        return view('erp.customers', compact('customers'));
    }

    public function customer(Request $request, int $id): mixed
    {
        $customer = Customer::where('establishment_id', $request->user()->establishment_id)->with(['creditApprover', 'orders', 'receipts.order'])->findOrFail($id);
        $creditSales = Sale::where('customer_id', $customer->id)->whereNotNull('credit_due_at')->orderBy('credit_due_at')->get()->filter(fn (Sale $sale) => $sale->balance() > 0);
        $exposure = $this->credit->exposure($customer);
        $quotations = Quotation::where('customer_id', $customer->id)->orderByDesc('id')->limit(30)->get();

        return view('erp.customer', compact('customer', 'creditSales', 'exposure', 'quotations'));
    }

    public function index(Request $request): mixed
    {
        $establishment = $request->user()->establishment_id;
        $quotations = Quotation::where('establishment_id', $establishment)->with('customer')->orderByRaw("state IN ('draft', 'issued') DESC")->orderByDesc('id')->paginate(30, ['*'], 'cotacoes');
        $orders = B2bOrder::where('establishment_id', $establishment)->with(['customer', 'lines'])->orderByRaw("state IN ('confirmed', 'in_progress', 'partially_delivered') DESC")->orderByDesc('id')->paginate(30, ['*'], 'encomendas');
        $customers = Customer::where('establishment_id', $establishment)->where('active', true)->orderBy('name')->get();

        return view('erp.b2b', compact('quotations', 'orders', 'customers'));
    }

    public function quotation(Request $request, int $id): mixed
    {
        $establishment = $request->user()->establishment_id;
        $quotation = Quotation::where('establishment_id', $establishment)->with(['customer', 'lines', 'order'])->findOrFail($id);
        $versions = Quotation::where('series', $quotation->series)->orderBy('revision')->get();
        $products = Product::where('establishment_id', $establishment)->where('active', true)->orderBy('name')->get();

        return view('erp.quotation', compact('quotation', 'versions', 'products'));
    }

    public function order(Request $request, int $id): mixed
    {
        $establishment = $request->user()->establishment_id;
        $order = B2bOrder::where('establishment_id', $establishment)->with(['customer', 'quotation', 'lines.productionOrders', 'receipts', 'deliveries.sale'])->findOrFail($id);
        $locations = StockLocation::where('establishment_id', $establishment)->where('active', true)->orderBy('name')->get();
        $producible = Product::whereIn('id', $order->lines->pluck('product_id'))->where('stock_tracked', true)->whereHas('activeRecipe')->pluck('id')->all();

        return view('erp.order', compact('order', 'locations', 'producible'));
    }
}
