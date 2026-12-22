<?php

namespace App\Http\Controllers\Kds;

use App\Actions\Pos\Kitchen;
use App\Actions\Pos\Printing;
use App\Actions\Printing\PrintQueue;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\KitchenTicket;
use App\Support\Audit;
use App\Support\PosTerminal;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Kitchen display (KDS, OP-04): one queue for the whole kitchen, on a device bound with its own credential. */
final class KitchenController extends Controller
{
    /** Cancelled tickets stay on the screen for this long so the kitchen notices them. */
    public const CANCELLED_MINUTES = 30;

    public function display(Request $request): PosTerminal
    {
        $binding = $request->session()->get('kds_display', []);
        $display = new PosTerminal((int) ($binding['id'] ?? 0), (string) ($binding['fingerprint'] ?? ''), 'KDS');
        $display->resolve($request->user());

        return $display;
    }

    public function bind(Request $request): mixed
    {
        $data = $request->validate(['display_secret' => ['required', 'string', 'size:64']]);
        $device = Device::where('establishment_id', $request->user()->establishment_id)->where('kind', 'KDS')->where('active', true)
            ->where('credential_hash', hash('sha256', $data['display_secret']))->first();
        abort_unless($device, 422, 'A credencial não corresponde a um KDS ativo deste restaurante.');
        $request->session()->put('kds_display', ['id' => $device->id, 'fingerprint' => $device->credential_hash]);
        Audit::record($request->user(), 'kds.display.bound', context: ['source' => $device->code]);

        return redirect()->route('kds.index')->with('status', 'Ecrã de cozinha vinculado.');
    }

    public function unbind(Request $request): mixed
    {
        $request->session()->forget('kds_display');

        return redirect()->route('kds.index');
    }

    public function index(Request $request): mixed
    {
        if (! $request->session()->has('kds_display')) {
            return view('kds.bind');
        }
        try {
            $device = $this->display($request)->resolve($request->user());
        } catch (HttpException) {
            return view('kds.bind', ['revoked' => true]);
        }

        return view('kds.index', ['device' => $device, 'tickets' => $this->queue($request), 'printer' => PrintQueue::printerFor($device)]);
    }

    /** Board fragment polled by the screen. */
    public function board(Request $request): mixed
    {
        $this->display($request);

        return view('kds.board', ['tickets' => $this->queue($request), 'printer' => PrintQueue::printerFor(Device::find($this->display($request)->id))]);
    }

    /** Stand-alone page (not refreshed by the board) to start a ticket with the manager's authorisation for a stock shortage. */
    public function shortage(Request $request, int $id): mixed
    {
        $this->display($request);
        $ticket = KitchenTicket::where('establishment_id', $request->user()->establishment_id)->with('lines')->findOrFail($id);
        abort_unless($ticket->state === 'pending', 409, 'Este pedido já não está por preparar.');

        return view('kds.shortage', ['ticket' => $ticket]);
    }

    public function command(Request $request, string $operation, Kitchen $kitchen, Printing $printing): mixed
    {
        $operations = ['start' => [$kitchen, 'start'], 'ready' => [$kitchen, 'ready'], 'print' => [$printing, 'request'], 'print-result' => [$printing, 'result']];
        abort_unless(isset($operations[$operation]), 404);
        try {
            $result = $operations[$operation]($request->user(), $this->display($request), $request->except(['_token', '_method']));
        } catch (ValidationException|HttpException $e) {
            Audit::record($request->user(), 'kds.operation.denied', context: ['source' => $operation, 'reason' => 'Operação recusada sem efeitos.']);
            throw $e;
        }
        if ($request->expectsJson()) {
            return response()->json($result);
        }
        if ($result['type'] === 'print_job' && isset($result['queued'])) {
            return redirect()->route('kds.index')->with('status', 'Pedido enviado para a fila da impressora '.$result['printer'].'.');
        }
        if ($result['type'] === 'print_job') {
            return redirect()->route('kds.print', $result['id'])->with(isset($result['recorded']) ? ['status' => 'Resultado da impressão registado.'] : ['print_new' => $result['id']]);
        }

        return redirect()->route('kds.index')->with('status', 'Pedido '.$result['number'].' · '.KitchenTicket::STATES[$result['state']].'.');
    }

    /** @return Collection<int, KitchenTicket> */
    private function queue(Request $request): Collection
    {
        return KitchenTicket::where('establishment_id', $request->user()->establishment_id)
            ->where(fn ($query) => $query->whereIn('state', KitchenTicket::OPEN_STATES)
                ->orWhere(fn ($cancelled) => $cancelled->where('state', 'cancelled')->where('cancelled_at', '>=', now()->subMinutes(self::CANCELLED_MINUTES))))
            ->with(['lines', 'latestPrint', 'latestBarPrint'])->orderBy('sent_at')->orderBy('id')->limit(120)->get();
    }
}
