<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\B2bOrder;
use App\Models\CashSession;
use App\Models\ReceivingAccount;
use Illuminate\Http\Request;

/** B2B orders at the cash desk: deposits, partial deliveries and hand-over (PR-10). */
final class B2bCounterController extends Controller
{
    public function __construct(private CounterController $counter) {}

    public function index(Request $request): mixed
    {
        $this->counter->terminal($request);
        $orders = B2bOrder::where('establishment_id', $request->user()->establishment_id)->whereIn('state', B2bOrder::OPEN_STATES)
            ->with(['customer', 'lines', 'receipts'])->orderBy('expected_at')->orderBy('id')->get();
        $awaiting = B2bOrder::where('establishment_id', $request->user()->establishment_id)->whereHas('deliveries', fn ($q) => $q->where('state', 'awaiting_payment'))
            ->whereNotIn('state', B2bOrder::OPEN_STATES)->with(['customer', 'lines', 'receipts'])->get();

        return view('pos.b2b', ['orders' => $orders->concat($awaiting)]);
    }

    public function show(Request $request, int $id): mixed
    {
        $terminal = $this->counter->terminal($request);
        $order = B2bOrder::where('establishment_id', $request->user()->establishment_id)
            ->with(['customer', 'lines', 'receipts', 'deliveries.sale'])->findOrFail($id);
        $accounts = ReceivingAccount::where('establishment_id', $request->user()->establishment_id)->where('active', true)->orderBy('name')->get();
        $canReceive = CashSession::where('establishment_id', $request->user()->establishment_id)->where('device_id', $terminal->id)
            ->where('operator_id', $request->user()->id)->where('state', 'open')->exists();

        return view('pos.b2b-order', compact('order', 'accounts', 'canReceive'));
    }
}
