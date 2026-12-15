<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\B2bOrder;
use App\Models\CashSession;
use App\Models\CustomerReceipt;
use App\Models\FinanceObligation;
use App\Models\ObligationPayment;
use App\Models\ReceivingAccount;
use Illuminate\Http\Request;

/** Cash leaving through the cash desk: approved obligations paid in cash and refunds of customer credit (PR-11). */
final class PayoutController extends Controller
{
    public function __construct(private CounterController $counter) {}

    public function index(Request $request): mixed
    {
        $terminal = $this->counter->terminal($request);
        $establishment = $request->user()->establishment_id;
        $session = CashSession::where('establishment_id', $establishment)->where('device_id', $terminal->id)
            ->where('operator_id', $request->user()->id)->where('state', 'open')->first();
        $obligations = FinanceObligation::where('establishment_id', $establishment)->where('state', 'approved')->whereColumn('paid_cents', '<', 'amount_cents')
            ->orderByRaw('due_at IS NULL')->orderBy('due_at')->orderBy('id')->get();
        $payments = $session ? ObligationPayment::where('cash_session_id', $session->id)->with('obligation')->orderByDesc('id')->get() : collect();
        $credits = CustomerReceipt::where('establishment_id', $establishment)->where('state', 'confirmed')->whereRaw('allocated_cents + refunded_cents < amount_cents')
            ->where(fn ($q) => $q->whereNull('b2b_order_id')->orWhereHas('order', fn ($o) => $o->whereNotIn('state', B2bOrder::OPEN_STATES)))
            ->with(['customer', 'order'])->orderBy('customer_id')->get();
        $accounts = ReceivingAccount::where('establishment_id', $establishment)->where('active', true)->orderBy('name')->get();

        return view('pos.payouts', compact('session', 'obligations', 'payments', 'credits', 'accounts'));
    }
}
