<?php

namespace App\Http\Controllers\Pos;

use App\Actions\Mvl\Calls;
use App\Actions\Mvl\QrApproval;
use App\Actions\Pos\Catalog;
use App\Http\Controllers\Controller;
use App\Models\CashSession;
use App\Models\DeliveryZone;
use App\Models\Hall;
use App\Models\KitchenTicket;
use App\Models\Product;
use App\Models\ServiceAccount;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TableController extends Controller
{
    public function __construct(private CounterController $counter, private QrApproval $approval, private Calls $calls) {}

    public function index(Request $request): mixed
    {
        $this->counter->terminal($request);
        $establishment = $request->user()->establishment_id;
        $halls = Hall::where('establishment_id', $establishment)->where('active', true)->orderBy('name')
            ->with(['tables' => fn ($query) => $query->where('active', true)->orderBy('code')])->get();
        $occupied = DB::table('service_account_tables')->where('establishment_id', $establishment)->whereNull('released_at')
            ->pluck('service_account_id', 'restaurant_table_id');
        $accounts = ServiceAccount::where('establishment_id', $establishment)->where('channel', 'table')->where('state', 'open')->with(['tables', 'items', 'sales'])->orderBy('id')->get()->keyBy('id');
        $ready = KitchenTicket::where('kitchen_tickets.establishment_id', $establishment)->where('state', 'ready')
            ->join('kitchen_ticket_lines', 'kitchen_ticket_lines.kitchen_ticket_id', '=', 'kitchen_tickets.id')
            ->join('service_items', 'service_items.id', '=', 'kitchen_ticket_lines.service_item_id')
            ->whereIn('service_items.service_account_id', $accounts->keys())
            ->selectRaw('service_items.service_account_id AS account_id, COUNT(DISTINCT kitchen_tickets.id) AS total')
            ->groupBy('service_items.service_account_id')->pluck('total', 'account_id');

        $qrWaiting = $request->user()->hasPermission('orders.qr.approve') ? $this->approval->awaiting($establishment)->count() : 0;
        $callsWaiting = $this->calls->active($establishment)->where('state', 'open')->count();

        return view('pos.tables', compact('halls', 'occupied', 'accounts', 'ready', 'qrWaiting', 'callsWaiting'));
    }

    /** Takeaway and delivery orders (UI-11): open ones and those finished today. */
    public function channels(Request $request): mixed
    {
        $this->counter->terminal($request);
        $establishment = $request->user()->establishment_id;
        $open = ServiceAccount::where('establishment_id', $establishment)->where('channel', '<>', 'table')->where('state', 'open')
            ->with(['items', 'zone'])->orderBy('id')->get();
        $finished = ServiceAccount::where('establishment_id', $establishment)->where('channel', '<>', 'table')->where('state', 'closed')
            ->where('closed_at', '>=', now('Africa/Maputo')->startOfDay()->utc())->latest('closed_at')->limit(50)->get();
        $zones = DeliveryZone::where('establishment_id', $establishment)->where('active', true)->orderBy('name')->get();

        return view('pos.channels', compact('open', 'finished', 'zones'));
    }

    public function show(Request $request, int $id): mixed
    {
        $terminal = $this->counter->terminal($request);
        $establishment = $request->user()->establishment_id;
        $account = ServiceAccount::where('establishment_id', $establishment)->with(['tables', 'items', 'sales'])->findOrFail($id);
        if ($account->state === 'merged') {
            return redirect()->route('pos.tables.show', $account->merged_into_id)->with('status', 'Este atendimento foi junto a outro.');
        }
        $products = Product::where('establishment_id', $establishment)->where('active', true)->where('pos_enabled', true)
            ->whereHas('category', fn ($query) => $query->where('active', true))->with('category')->orderBy('name')->get();
        $prices = $products->mapWithKeys(fn ($product) => [$product->id => Catalog::currentPrice($product)]);
        $busy = DB::table('service_account_tables')->where('establishment_id', $establishment)->whereNull('released_at')->pluck('restaurant_table_id');
        $freeTables = Hall::where('establishment_id', $establishment)->where('active', true)->orderBy('name')
            ->with(['tables' => fn ($query) => $query->where('active', true)->whereNotIn('id', $busy)->orderBy('code')])->get()
            ->flatMap(fn ($hall) => $hall->tables);
        $targets = ServiceAccount::where('establishment_id', $establishment)->where('channel', 'table')->where('state', 'open')->whereKeyNot($account->id)->with('tables')->orderBy('id')->get();
        $zones = DeliveryZone::where('establishment_id', $establishment)->where(fn ($query) => $query->where('active', true)->orWhereKey($account->delivery_zone_id))->orderBy('name')->get();
        $cancellations = DB::table('service_item_cancellations')->whereIn('service_item_id', $account->items->pluck('id'))->orderBy('id')->get()->groupBy('service_item_id');
        $canSell = CashSession::where('establishment_id', $establishment)->where('device_id', $terminal->id)
            ->where('operator_id', $request->user()->id)->where('state', 'open')->exists();
        $pendingCents = $account->items->sum(fn ($item) => $item->remainingCents());
        $tickets = $account->kitchenTickets()->with('lines')->get();
        $delivered = $tickets->where('state', 'delivered')->flatMap(fn ($ticket) => $ticket->lines)->groupBy('service_item_id')
            ->map(fn ($lines) => $lines->reduce(fn ($sum, $line) => $sum->plus($line->attached()), BigDecimal::zero()));

        return view('pos.service', compact('account', 'products', 'prices', 'freeTables', 'targets', 'cancellations', 'canSell', 'pendingCents', 'tickets', 'delivered', 'zones'));
    }
}
