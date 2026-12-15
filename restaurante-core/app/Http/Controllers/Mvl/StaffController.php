<?php

namespace App\Http\Controllers\Mvl;

use App\Actions\Mvl\Calls;
use App\Actions\Mvl\QrApproval;
use App\Actions\Mvl\Staff;
use App\Actions\Pos\Catalog;
use App\Actions\Pos\Kitchen;
use App\Actions\Pos\TableService;
use App\Http\Controllers\Controller;
use App\Models\Hall;
use App\Models\KitchenTicket;
use App\Models\Product;
use App\Models\QrCall;
use App\Models\QrOrder;
use App\Models\ServiceAccount;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * MVL staff on a phone (MVL-A, MVL-01): tables, table service, kitchen states and the bill request. It reuses the
 * POS table actions without a cash terminal and offers no operation that sells or receives money (PG-06, TS-24).
 */
final class StaffController extends Controller
{
    /** Operations a waiter can run here; payments, sales and closing are deliberately absent. */
    private const OPERATIONS = ['table-open', 'table-add', 'table-item', 'table-send', 'table-cancel-item', 'kitchen-deliver', 'bill-request', 'qr-approve', 'qr-reject', 'call-accept', 'call-done'];

    public function __construct(private QrApproval $approval, private Calls $calls) {}

    public function index(Request $request): mixed
    {
        $establishment = $request->user()->establishment_id;
        $halls = Hall::where('establishment_id', $establishment)->where('active', true)->orderBy('name')
            ->with(['tables' => fn ($query) => $query->where('active', true)->orderBy('code')])->get();
        $occupied = DB::table('service_account_tables')->where('establishment_id', $establishment)->whereNull('released_at')->pluck('service_account_id', 'restaurant_table_id');
        $accounts = ServiceAccount::where('establishment_id', $establishment)->where('channel', 'table')->where('state', 'open')->with(['items', 'sales'])->get()->keyBy('id');
        $ready = $this->readyTickets($establishment, $accounts->keys()->all());
        $qrOrders = $this->qrOrders($request);
        $calls = $this->calls->active($establishment);

        return view('mvl.tables', compact('halls', 'occupied', 'accounts', 'ready', 'qrOrders', 'calls'));
    }

    /** Customer calls (MVL-C) and QR orders waiting for staff (MVL-B), polled by the tables screen. */
    public function qr(Request $request): mixed
    {
        return view('mvl.queue', ['qrOrders' => $this->qrOrders($request), 'calls' => $this->calls->active($request->user()->establishment_id)]);
    }

    private function qrOrders(Request $request): Collection
    {
        return $request->user()->hasPermission('orders.qr.approve') ? $this->approval->awaiting($request->user()->establishment_id) : collect();
    }

    public function show(Request $request, int $id): mixed
    {
        $account = ServiceAccount::where('establishment_id', $request->user()->establishment_id)->where('channel', 'table')->findOrFail($id);
        if ($account->state === 'merged') {
            return redirect()->route('mvl.tables.show', $account->merged_into_id)->with('status', 'Esta mesa foi junta a outro atendimento.');
        }
        $products = Product::where('establishment_id', $account->establishment_id)->where('active', true)->where('pos_enabled', true)
            ->whereHas('category', fn ($query) => $query->where('active', true))->with('category')->orderBy('name')->get();
        $prices = $products->mapWithKeys(fn ($product) => [$product->id => Catalog::currentPrice($product)]);
        $busy = DB::table('service_account_tables')->where('establishment_id', $account->establishment_id)->whereNull('released_at')->pluck('restaurant_table_id');
        $freeTables = Hall::where('establishment_id', $account->establishment_id)->where('active', true)->orderBy('name')
            ->with(['tables' => fn ($query) => $query->where('active', true)->whereNotIn('id', $busy)->orderBy('code')])->get()->flatMap(fn ($hall) => $hall->tables);

        return view('mvl.service', $this->liveData($account) + compact('products', 'prices', 'freeTables'));
    }

    /** The live part of a table service, polled by the phone to follow the kitchen. */
    public function live(Request $request, int $id): mixed
    {
        $account = ServiceAccount::where('establishment_id', $request->user()->establishment_id)->where('channel', 'table')->findOrFail($id);

        return view('mvl.live', $this->liveData($account));
    }

    /** @return array{account: ServiceAccount, tickets: Collection<int, KitchenTicket>, qrOrders: Collection<int, QrOrder>, calls: Collection<int, QrCall>} */
    private function liveData(ServiceAccount $account): array
    {
        $account->load(['tables', 'items', 'billRequester']);
        $qrOrders = $account->state === 'open' && auth()->user()->hasPermission('orders.qr.approve')
            ? $this->approval->awaiting($account->establishment_id, $account->tables->pluck('id')->all()) : collect();
        $calls = $account->state === 'open' ? $this->calls->active($account->establishment_id, $account->tables->pluck('id')->all()) : collect();

        return ['account' => $account, 'tickets' => $account->kitchenTickets()->with('lines')->get(), 'qrOrders' => $qrOrders, 'calls' => $calls];
    }

    public function command(Request $request, string $operation, Staff $staff, TableService $tables, Kitchen $kitchen): mixed
    {
        abort_unless(in_array($operation, self::OPERATIONS, true), 404);
        $actor = $request->user();
        $data = $request->except(['_token', '_method']);
        try {
            $result = match ($operation) {
                'table-open' => $staff->openOrResume($actor, $data),
                'table-add' => $tables->addTable($actor, null, $data),
                'table-item' => $tables->item($actor, null, $data),
                'table-send' => $tables->send($actor, null, $data),
                'table-cancel-item' => $tables->cancelItem($actor, null, $data),
                'kitchen-deliver' => $kitchen->deliver($actor, null, $data),
                'bill-request' => $staff->requestBill($actor, $data),
                'qr-approve' => $this->approval->approve($actor, $data),
                'qr-reject' => $this->approval->reject($actor, $data),
                'call-accept' => $this->calls->accept($actor, $data),
                'call-done' => $this->calls->done($actor, $data),
            };
        } catch (ValidationException|HttpException $e) {
            Audit::record($actor, 'mvl.operation.denied', context: ['source' => $operation, 'reason' => 'Operação recusada sem efeitos.']);
            throw $e;
        }
        if ($request->expectsJson()) {
            return response()->json($result);
        }
        $account = match ($operation) {
            'kitchen-deliver' => (int) ($data['account_id'] ?? 0),
            'qr-approve' => $result['service_account_id'] ?? 0,
            'qr-reject', 'call-accept', 'call-done' => 0,
            default => $result['id'],
        };
        $status = match ($operation) {
            'table-open' => $result['resumed'] ? 'Esta mesa já tinha atendimento aberto: continua no mesmo.' : 'Mesa aberta.',
            'table-add' => 'Mesa junta a este atendimento.',
            'table-item' => 'Produto adicionado. Ainda não foi enviado para a cozinha.',
            'table-send' => 'Enviado para a cozinha · pedido '.$result['number'].'.',
            'table-cancel-item' => 'Cancelamento autorizado e registado.',
            'kitchen-deliver' => 'Pedido '.$result['number'].' entregue na mesa.',
            'bill-request' => $result['repeated'] ? 'A conta já tinha sido pedida ao caixa.' : 'Conta pedida ao caixa. O pagamento é feito no caixa.',
            'qr-approve' => match ($result['state']) {
                'approved' => 'Pedido Q-'.$result['id'].' aprovado e enviado para a cozinha · pedido '.$result['number'].'.',
                'review' => 'O preço mudou desde o envio: o pedido Q-'.$result['id'].' voltou ao cliente para aceitar os novos valores.',
                default => 'A sessão do cliente terminou: o pedido Q-'.$result['id'].' expirou sem ir para a cozinha.',
            },
            'qr-reject' => 'Pedido Q-'.$result['id'].' recusado. O cliente vê o motivo.',
            'call-accept' => match ($result['state']) {
                'accepted' => 'Chamada aceite: o cliente vê que vem a caminho.'.(($result['bill_forwarded_to'] ?? null) ? ' O caixa vê «Conta pedida».' : ''),
                default => 'A sessão do cliente terminou: a chamada expirou.',
            },
            'call-done' => 'Chamada concluída.',
        };

        return $account ? redirect()->route('mvl.tables.show', $account)->with('status', $status) : redirect()->route('mvl.index')->with('status', $status);
    }

    /** @param  list<int>  $accounts  @return array<int, int> */
    private function readyTickets(int $establishment, array $accounts): array
    {
        return KitchenTicket::where('kitchen_tickets.establishment_id', $establishment)->where('state', 'ready')
            ->join('kitchen_ticket_lines', 'kitchen_ticket_lines.kitchen_ticket_id', '=', 'kitchen_tickets.id')
            ->join('service_items', 'service_items.id', '=', 'kitchen_ticket_lines.service_item_id')
            ->whereIn('service_items.service_account_id', $accounts)
            ->selectRaw('service_items.service_account_id AS account_id, COUNT(DISTINCT kitchen_tickets.id) AS total')
            ->groupBy('service_items.service_account_id')->pluck('total', 'account_id')->all();
    }
}
