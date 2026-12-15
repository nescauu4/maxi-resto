<?php

namespace App\Http\Controllers\Erp;

use App\Actions\Erp\FinanceReport;
use App\Http\Controllers\Controller;
use App\Models\CustomerReceipt;
use App\Models\FinanceObligation;
use App\Models\PaymentAttempt;
use App\Models\PurchaseOrder;
use App\Models\ReceivingAccount;
use App\Models\ReconciliationLine;
use App\Models\Supplier;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** Operational finance (ERP-09/ERP-10): summary, payables and digital reconciliation. Writes go through the command controller. */
final class FinanceController extends Controller
{
    public function summary(Request $request, FinanceReport $report): mixed
    {
        [$from, $to] = $this->period($request);
        $summary = $report->summary($request->user()->establishment_id, $from, $to);

        return view('erp.finance', compact('summary', 'from', 'to'));
    }

    public function payables(Request $request): mixed
    {
        $establishment = $request->user()->establishment_id;
        $filter = in_array($request->query('estado'), ['abertas', 'todas'], true) ? $request->query('estado') : 'abertas';
        $obligations = FinanceObligation::where('establishment_id', $establishment)->with('supplier')
            ->when($filter === 'abertas', fn ($q) => $q->whereIn('state', ['requested', 'approved']))
            ->orderByRaw("state = 'requested' DESC")->orderByRaw('due_at IS NULL')->orderBy('due_at')->orderByDesc('id')->paginate(40)->withQueryString();
        $purchases = PurchaseOrder::where('establishment_id', $establishment)->where('state', 'received')
            ->whereNotIn('id', FinanceObligation::whereNotNull('purchase_order_id')->select('purchase_order_id'))->with('supplier')->orderByDesc('received_at')->limit(50)->get();
        $suppliers = Supplier::where('establishment_id', $establishment)->where('active', true)->orderBy('name')->get();

        return view('erp.payables', compact('obligations', 'purchases', 'suppliers', 'filter'));
    }

    public function obligation(Request $request, int $id): mixed
    {
        $obligation = FinanceObligation::where('establishment_id', $request->user()->establishment_id)
            ->with(['supplier', 'purchase', 'creator', 'decider', 'payments.actor'])->findOrFail($id);

        return view('erp.obligation', compact('obligation'));
    }

    public function reconciliation(Request $request): mixed
    {
        $establishment = $request->user()->establishment_id;
        [$from, $to] = $this->period($request);
        $accounts = ReceivingAccount::where('establishment_id', $establishment)->orderBy('name')->get();
        $lines = ReconciliationLine::where('establishment_id', $establishment)->with(['account', 'resolver'])
            ->orderByRaw("status IN ('divergent', 'unmatched') DESC")->orderByDesc('id')->paginate(50, ['*'], 'linhas');
        $start = $from->setTimezone('Africa/Maputo')->startOfDay()->utc();
        $end = $to->setTimezone('Africa/Maputo')->addDay()->startOfDay()->utc();
        $reconciled = fn (string $type) => ReconciliationLine::where('match_type', $type)->select('match_id');
        // Digital money registered at the cash desk that no statement line proves yet (ERP-09: «venda sem evidência»).
        $unproved = PaymentAttempt::where('establishment_id', $establishment)->where('method', '<>', 'cash')->whereIn('state', ['pending', 'confirmed'])
            ->whereBetween('created_at', [$start, $end])->whereNotIn('id', $reconciled('payment'))->with('account')->orderBy('created_at')->get();
        $unprovedDeposits = CustomerReceipt::where('establishment_id', $establishment)->where('method', '<>', 'cash')
            ->whereBetween('created_at', [$start, $end])->whereNotIn('id', $reconciled('customer_receipt'))->with('customer')->orderBy('created_at')->get();

        return view('erp.reconciliation', compact('accounts', 'lines', 'unproved', 'unprovedDeposits', 'from', 'to'));
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function period(Request $request): array
    {
        $valid = $request->validate(['de' => ['nullable', 'date_format:Y-m-d'], 'ate' => ['nullable', 'date_format:Y-m-d', ...($request->filled('de') ? ['after_or_equal:de'] : [])]]);
        $today = CarbonImmutable::now('Africa/Maputo')->startOfDay();
        $from = isset($valid['de']) ? CarbonImmutable::parse($valid['de'], 'Africa/Maputo') : $today->startOfMonth();
        $to = isset($valid['ate']) ? CarbonImmutable::parse($valid['ate'], 'Africa/Maputo') : $today;

        return [$from, $to];
    }
}
