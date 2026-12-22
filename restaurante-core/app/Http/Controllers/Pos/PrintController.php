<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Kds\KitchenController;
use App\Models\CashSession;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\PrintJob;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Http\Request;

/** Printable copy of a print job: 80 mm receipt or invoice (also A4) for the POS, kitchen ticket for the KDS. */
final class PrintController extends Controller
{
    public function receipt(Request $request, int $id, CounterController $counter): mixed
    {
        $counter->terminal($request);

        return $this->page($request, $id, ['sale_receipt', 'invoice']);
    }

    public function kitchen(Request $request, int $id, KitchenController $kitchen): mixed
    {
        $kitchen->display($request);

        return $this->page($request, $id, ['kitchen_ticket', 'snack_bar_ticket']);
    }

    /** @param list<string> $types */
    private function page(Request $request, int $id, array $types): mixed
    {
        $establishment = $request->user()->establishment_id;
        $job = PrintJob::where('establishment_id', $establishment)->whereIn('document_type', $types)->with(['requester', 'device', 'printer'])->findOrFail($id);
        $type = $job->document_type;
        $copies = PrintJob::where('establishment_id', $establishment)->where('document_type', $type)->where('document_id', $job->document_id)->orderBy('copy_number')->get();
        $data = ['job' => $job, 'copies' => $copies, 'establishment' => Establishment::findOrFail($establishment)];
        if ($type === 'invoice') {
            $invoice = Invoice::where('establishment_id', $establishment)->with(['lines', 'operator', 'credited', 'sale'])->findOrFail($job->document_id);
            $data += ['invoice' => $invoice, 'sale' => $invoice->sale, 'a4' => $request->query('papel', $invoice->sale->b2b_order_id ? 'a4' : '80mm') === 'a4'];
        } elseif ($type === 'sale_receipt') {
            $sale = Sale::where('establishment_id', $establishment)->with(['lines', 'payments.account', 'serviceAccount'])->findOrFail($job->document_id);
            $session = CashSession::with('device')->find($sale->cash_session_id);
            $data += ['sale' => $sale, 'operator' => User::find($sale->operator_id), 'session' => $session];
        } else {
            $data['ticket'] = KitchenTicket::where('establishment_id', $establishment)->with(['lines', 'latestBarPrint'])->findOrFail($job->document_id);
        }

        return view('print.document', $data);
    }
}
