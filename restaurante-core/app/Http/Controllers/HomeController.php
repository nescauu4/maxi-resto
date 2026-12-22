<?php

namespace App\Http\Controllers;

use App\Actions\Erp\SalesOverview;
use App\Models\KitchenTicket;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** Home page: sales figures for who reads reports, kitchen counters for who works with orders, and the open modules. */
final class HomeController extends Controller
{
    public function __invoke(Request $request, SalesOverview $overview): mixed
    {
        $user = $request->user();
        $figures = $user->can('erp.access') && $user->can('reports.read') ? $overview->build($user->establishment_id) : null;
        $kitchen = null;
        if ($user->can('kitchen.prepare') || $user->can('orders.create') || $user->can('cash.read')) {
            $tickets = KitchenTicket::where('establishment_id', $user->establishment_id);
            $kitchen = (clone $tickets)->whereIn('state', ['pending', 'preparing', 'ready'])->selectRaw('state, COUNT(*) AS total')->groupBy('state')->pluck('total', 'state')->all();
            $kitchen['delivered'] = (clone $tickets)->where('state', 'delivered')->where('delivered_at', '>=', CarbonImmutable::now('Africa/Maputo')->startOfDay()->utc())->count();
        }

        return view('home', compact('figures', 'kitchen'));
    }
}
