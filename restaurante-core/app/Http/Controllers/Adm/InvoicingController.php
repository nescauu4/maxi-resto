<?php

namespace App\Http\Controllers\Adm;

use App\Actions\Pos\Invoices;
use App\Actions\Restaurant\ManageInvoicing;
use App\Http\Controllers\Controller;
use App\Models\Establishment;
use App\Models\InvoiceSetting;
use App\Models\TaxRate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Fiscal data of the restaurant, IVA rates and whether invoices are issued (DEC-026). */
class InvoicingController extends Controller
{
    public function index(Request $request): View
    {
        $establishment = Establishment::findOrFail($request->user()->establishment_id);

        return view('adm.invoicing', [
            'establishment' => $establishment,
            'settings' => InvoiceSetting::where('establishment_id', $establishment->id)->with('defaultRate')->first(),
            'rates' => TaxRate::where('establishment_id', $establishment->id)->orderByDesc('active')->orderByDesc('rate_bp')->get(),
            'problem' => Invoices::blocked($establishment->id),
        ]);
    }

    public function update(Request $request, ManageInvoicing $invoicing): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $settings = $invoicing->save($request->user(), $request->except(['_token', '_method', 'current_password']) + ['enabled' => false]);

        return redirect()->route('adm.invoicing')->with('status', $settings->enabled ? 'Dados guardados. As faturas estão ligadas.' : 'Dados guardados. As faturas estão desligadas.');
    }

    public function storeRate(Request $request, ManageInvoicing $invoicing): RedirectResponse
    {
        $rate = $invoicing->addRate($request->user(), $request->only(['name', 'rate', 'note', 'reason']));

        return redirect()->route('adm.invoicing')->with('status', 'Taxa «'.$rate->name.'» criada. Escolha-a nos produtos em que se aplica.');
    }

    public function toggleRate(Request $request, int $id, ManageInvoicing $invoicing): RedirectResponse
    {
        $rate = $invoicing->toggleRate($request->user(), $id, $request->only(['active', 'reason']));

        return redirect()->route('adm.invoicing')->with('status', 'Taxa «'.$rate->name.'» '.($rate->active ? 'ativada.' : 'desativada.'));
    }
}
