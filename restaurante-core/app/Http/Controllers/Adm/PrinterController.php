<?php

namespace App\Http\Controllers\Adm;

use App\Actions\Printing\ManagePrinters;
use App\Actions\Printing\PrintQueue;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\Invoice;
use App\Models\PrintJob;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** DEV-A: printers, the POS/KDS that use them, the print service state and the latest copies. */
class PrinterController extends Controller
{
    public function index(Request $request): View
    {
        $establishment = $request->user()->establishment_id;
        $devices = Device::where('establishment_id', $establishment)->with('printerSetting')->orderBy('kind')->orderBy('code')->get();
        $jobs = PrintJob::where('establishment_id', $establishment)->whereNotNull('printer_id')->with(['printer', 'requester'])->latest('id')->limit(30)->get();

        return view('adm.printers.index', [
            'printers' => $devices->where('kind', 'PRINT')->values(),
            'terminals' => $devices->whereIn('kind', ['POS', 'KDS'])->values(),
            'ready' => $devices->filter(fn (Device $device) => PrintQueue::ready($device))->values(),
            'seen' => PrintQueue::serviceSeenSeconds(),
            'waiting' => PrintJob::where('establishment_id', $establishment)->whereIn('state', ['queued', 'sending'])->count(),
            'jobs' => $jobs,
            'invoices' => Invoice::whereIn('id', $jobs->where('document_type', 'invoice')->pluck('document_id'))->pluck('reference', 'id'),
        ]);
    }

    public function configure(Request $request, int $id, ManagePrinters $printers): RedirectResponse
    {
        $data = $request->only(['version', 'connection', 'target', 'columns', 'encoding', 'station', 'drawer_pin', 'reason']) + ['cut' => $request->boolean('cut')];
        $setting = $printers->configure($request->user(), $id, $data);

        return redirect()->route('adm.printers.index')->with('status', $setting->device->active ? 'Impressora configurada. Imprima a página de teste para confirmar.'
            : 'Impressora configurada, mas ainda inativa. Carregue em «Ativar» e emita a credencial.');
    }

    public function assign(Request $request, int $id, ManagePrinters $printers): RedirectResponse
    {
        $device = $printers->assign($request->user(), $id, $request->only(['version', 'printer_id', 'reason']));

        return redirect()->route('adm.printers.index')->with('status', $device->name.': '.($device->printer_id ? 'as cópias saem na impressora escolhida.' : 'imprime pelo navegador.'));
    }

    public function drawer(Request $request, int $id, ManagePrinters $printers): RedirectResponse
    {
        $printers->testDrawer($request->user(), $id);

        return redirect()->route('adm.printers.index')->with('status', 'Pedido enviado: a gaveta deve abrir dentro de segundos. Se não abrir, experimente o outro pino.');
    }

    public function test(Request $request, int $id, ManagePrinters $printers): RedirectResponse
    {
        $printers->test($request->user(), $id);

        return redirect()->route('adm.printers.index')->with('status', PrintQueue::serviceSeenSeconds() !== null && PrintQueue::serviceSeenSeconds() < 30
            ? 'Página de teste na fila. Deve sair dentro de segundos.'
            : 'Página de teste na fila, mas o serviço de impressão não está a correr: inicie-o no servidor.');
    }
}
