<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\Sale;
use App\Models\TaxRate;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Issued invoices and credit notes of a month: list, A4 copy, IVA per rate and the file for the accountant (DEC-026). */
final class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        [$month, $documents] = $this->month($request);
        $establishment = $request->user()->establishment_id;
        $since = InvoiceSetting::where('establishment_id', $establishment)->where('enabled', true)->value('enabled_at');
        $missing = $since ? Sale::where('establishment_id', $establishment)->where('confirmed_at', '>=', $since)->whereRaw('total_cents > adjusted_cents')
            ->where(fn (Builder $query) => $query->whereRaw('paid_cents - refunded_cents >= total_cents - adjusted_cents')->orWhereNotNull('credit_due_at'))
            ->whereNotIn('id', Invoice::where('establishment_id', $establishment)->select('sale_id'))->orderBy('id')->limit(20)->pluck('id') : collect();

        return view('erp.invoices', ['month' => $month, 'summary' => $this->summary((clone $documents)->get()), 'missing' => $missing,
            'documents' => $documents->with('credited')->orderByDesc('id')->paginate(30)->withQueryString()]);
    }

    public function show(Request $request, int $id): View
    {
        $invoice = Invoice::where('establishment_id', $request->user()->establishment_id)->with(['lines', 'operator', 'credited', 'credits'])->findOrFail($id);

        return view('erp.invoice', compact('invoice'));
    }

    public function export(Request $request): StreamedResponse
    {
        [$month, $documents] = $this->month($request);
        $rows = $documents->with('credited')->orderBy('id')->get();
        Audit::record($request->user(), 'invoices.exported', null, ['source' => http_build_query(['mes' => $month->format('Y-m'), 'documentos' => $rows->count()])]);

        return response()->streamDownload(function () use ($rows) {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            $put = fn (array $values) => fputcsv($stream, array_map(fn ($value) => ReportController::safe($value), $values), ';', '"', '');
            $money = fn (int $cents) => ReportController::plain($cents, 'money');
            $put(['Tipo', 'Documento', 'Ensaio', 'Data', 'Hora', 'NUIT do emitente', 'NUIT do cliente', 'Cliente', 'Taxa', 'Percentagem', 'Valor sem IVA', 'IVA', 'Total', 'Fatura corrigida', 'Motivo', 'Venda']);
            foreach ($rows as $document) {
                $sign = $document->kind === 'credit_note' ? -1 : 1;
                $issued = $document->issued_at->timezone(config('restaurant.timezone'));
                foreach ($document->taxes as $tax) {
                    $put([Invoice::KINDS[$document->kind], $document->reference, $document->live ? 'não' : 'sim', $issued->format('Y-m-d'), $issued->format('H:i:s'),
                        $document->issuer_nuit, $document->customer_nuit, $document->customer_name ?? 'Consumidor final', $tax['name'], TaxRate::percent($tax['rate_bp']),
                        $money($sign * $tax['net_cents']), $money($sign * $tax['tax_cents']), $money($sign * $tax['total_cents']),
                        $document->credited?->reference, $document->reason, $document->sale_id]);
                }
            }
            fclose($stream);
        }, 'faturas-'.$month->format('Y-m').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /** @return array{0: CarbonImmutable, 1: Builder<Invoice>} Month in Maputo and its documents. */
    private function month(Request $request): array
    {
        $valid = $request->validate(['mes' => ['nullable', 'date_format:Y-m']]);
        $zone = config('restaurant.timezone');
        $month = isset($valid['mes']) ? CarbonImmutable::createFromFormat('!Y-m', $valid['mes'], $zone) : CarbonImmutable::now($zone)->startOfMonth();

        return [$month, Invoice::where('establishment_id', $request->user()->establishment_id)
            ->where('issued_at', '>=', $month->utc())->where('issued_at', '<', $month->addMonth()->utc())];
    }

    /**
     * Credit notes count as negative.
     *
     * @param  Collection<int, Invoice>  $documents
     * @return array<string, mixed>
     */
    private function summary(Collection $documents): array
    {
        $rates = [];
        foreach ($documents as $document) {
            $sign = $document->kind === 'credit_note' ? -1 : 1;
            foreach ($document->taxes as $tax) {
                $rates[$tax['name']] ??= ['rate_bp' => $tax['rate_bp'], 'net_cents' => 0, 'tax_cents' => 0, 'total_cents' => 0];
                foreach (['net_cents', 'tax_cents', 'total_cents'] as $amount) {
                    $rates[$tax['name']][$amount] += $sign * $tax[$amount];
                }
            }
        }
        ksort($rates);

        return ['rates' => $rates, 'invoices' => $documents->where('kind', 'invoice')->count(), 'credit_notes' => $documents->where('kind', 'credit_note')->count(),
            'net_cents' => array_sum(array_column($rates, 'net_cents')), 'tax_cents' => array_sum(array_column($rates, 'tax_cents')), 'total_cents' => array_sum(array_column($rates, 'total_cents'))];
    }
}
