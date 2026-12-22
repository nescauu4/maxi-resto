<?php

namespace App\Http\Controllers\Pos;

use App\Actions\Pos\B2bCounter;
use App\Actions\Pos\CashRegister;
use App\Actions\Pos\Catalog;
use App\Actions\Pos\Channels;
use App\Actions\Pos\Corrections;
use App\Actions\Pos\Invoices;
use App\Actions\Pos\Kitchen;
use App\Actions\Pos\Orders;
use App\Actions\Pos\Payments;
use App\Actions\Pos\Payouts;
use App\Actions\Pos\Printing;
use App\Actions\Pos\Refunds;
use App\Actions\Pos\TableService;
use App\Actions\Printing\PrintQueue;
use App\Http\Controllers\Controller;
use App\Models\CashSession;
use App\Models\CashTransfer;
use App\Models\CustomerReceipt;
use App\Models\Device;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\PaymentAttempt;
use App\Models\PaymentRefund;
use App\Models\PosOrder;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\ReceivingAccount;
use App\Models\Sale;
use App\Support\Audit;
use App\Support\Money;
use App\Support\PosTerminal;
use Brick\Math\BigDecimal;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class CounterController extends Controller
{
    public function terminal(Request $request): PosTerminal
    {
        $binding = $request->session()->get('pos_terminal', []);
        $terminal = new PosTerminal((int) ($binding['id'] ?? 0), (string) ($binding['fingerprint'] ?? ''));
        $terminal->resolve($request->user());

        return $terminal;
    }

    public function bind(Request $request): mixed
    {
        $data = $request->validate(['terminal_secret' => ['required', 'string', 'size:64']]);
        $device = Device::where('establishment_id', $request->user()->establishment_id)->where('kind', 'POS')->where('active', true)
            ->where('credential_hash', hash('sha256', $data['terminal_secret']))->first();
        abort_unless($device, 422, 'A credencial não corresponde a um POS ativo deste restaurante.');
        $request->session()->put('pos_terminal', ['id' => $device->id, 'fingerprint' => $device->credential_hash]);
        Audit::record($request->user(), 'pos.terminal.bound', context: ['source' => $device->code]);

        return redirect()->route('pos.index')->with('status', 'Terminal vinculado.');
    }

    public function unbind(Request $request): mixed
    {
        $request->session()->forget('pos_terminal');

        return redirect()->route('pos.index');
    }

    public function index(Request $request): mixed
    {
        if (! $request->session()->has('pos_terminal')) {
            return view('pos.bind');
        }
        try {
            $terminal = $this->terminal($request)->resolve($request->user());
        } catch (HttpException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            return view('pos.bind', ['revoked' => true]);
        }
        $session = CashSession::where('establishment_id', $request->user()->establishment_id)
            ->where('device_id', $terminal->id)->where('state', '<>', 'closed')->with('operator')->first();
        $orders = PosOrder::where('establishment_id', $request->user()->establishment_id)->where('operator_id', $request->user()->id)
            ->where('state', 'draft')->where('cash_session_id', $session?->id)->withCount('lines')->latest('id')->get();
        $sales = Sale::where('establishment_id', $request->user()->establishment_id)->latest('id')->limit(15)->get();
        $closures = CashSession::where('establishment_id', $request->user()->establishment_id)->where('state', 'closed')->latest('id')->limit(10)->get();

        return view('pos.index', compact('terminal', 'session', 'orders', 'sales', 'closures'));
    }

    public function cash(Request $request): mixed
    {
        $terminal = $this->terminal($request)->resolve($request->user());
        $session = CashSession::where('establishment_id', $request->user()->establishment_id)->where('operator_id', $request->user()->id)
            ->where('device_id', $terminal->id)->where('state', '<>', 'closed')->first();
        $pending = $session ? PaymentAttempt::where('cash_session_id', $session->id)->unresolved()->get() : collect();
        $refunds = $session ? PaymentRefund::where('cash_session_id', $session->id)->where('state', 'pending')->get() : collect();
        $otherSessions = $session ? CashSession::where('establishment_id', $request->user()->establishment_id)->where('state', 'open')
            ->whereKeyNot($session->id)->with(['device', 'operator'])->orderBy('id')->get() : collect();
        $transfers = $session ? CashTransfer::where(fn ($query) => $query->where('source_session_id', $session->id)->orWhere('target_session_id', $session->id))
            ->with(['source.device', 'source.operator', 'target.device', 'target.operator'])->latest('id')->get() : collect();

        $deposits = $session ? CustomerReceipt::where('cash_session_id', $session->id)->where('state', 'pending')->get() : collect();
        $sales = Sale::where('establishment_id', $request->user()->establishment_id)->latest('id')->limit(5)->get();

        $drawer = (bool) PrintQueue::printerFor($terminal)?->printerSetting->drawer_pin;

        return view('pos.cash', compact('drawer', 'terminal', 'session', 'pending', 'refunds', 'deposits', 'otherSessions', 'transfers', 'sales'));
    }

    public function closure(Request $request, int $id): mixed
    {
        $this->terminal($request);
        $session = CashSession::where('establishment_id', $request->user()->establishment_id)->where('state', 'closed')->with(['device', 'operator'])->findOrFail($id);
        $approval = DB::table('pos_approvals')->where('establishment_id', $request->user()->establishment_id)
            ->where('operation', 'close')->where('snapshot->session_id', $id)->first();

        return view('pos.closure', compact('session', 'approval'));
    }

    public function order(Request $request, int $id): mixed
    {
        $this->terminal($request);
        $order = PosOrder::where('establishment_id', $request->user()->establishment_id)->where('operator_id', $request->user()->id)->with('lines')->findOrFail($id);
        if ($order->state === 'confirmed') {
            return redirect()->route('pos.sales.show', $order->sale);
        }
        $products = Product::where('establishment_id', $request->user()->establishment_id)->where('active', true)->where('pos_enabled', true)
            ->whereHas('category', fn ($q) => $q->where('active', true))->with('category')->orderBy('name')->get();
        $prices = $products->mapWithKeys(fn ($product) => [$product->id => Catalog::currentPrice($product)]);

        return view('pos.order', compact('order', 'products', 'prices'));
    }

    public function sale(Request $request, int $id): mixed
    {
        $this->terminal($request);
        $sale = Sale::where('establishment_id', $request->user()->establishment_id)->with(['lines', 'payments.account', 'refunds'])->findOrFail($id);
        $adjustments = DB::table('sale_adjustments')->where('sale_id', $sale->id)->orderBy('id')->get();
        $adjustmentLines = DB::table('sale_adjustment_lines')->join('sale_lines', 'sale_lines.id', '=', 'sale_adjustment_lines.sale_line_id')->whereIn('adjustment_id', $adjustments->pluck('id'))->get(['sale_adjustment_lines.*', 'sale_lines.name', 'sale_lines.unit'])->groupBy('adjustment_id');
        $returned = DB::table('sale_adjustment_lines')->whereIn('adjustment_id', $adjustments->pluck('id'))->selectRaw('sale_line_id, SUM(quantity) AS quantity, SUM(amount_cents) AS amount_cents')->groupBy('sale_line_id')->get()->keyBy('sale_line_id');
        $correctableLines = $sale->lines->filter(fn ($line) => BigDecimal::of($line->quantity)->isGreaterThan((string) ($returned->get($line->id)?->quantity ?? '0')))->values();
        $accounts = ReceivingAccount::where('establishment_id', $request->user()->establishment_id)->where('active', true)->orderBy('name')->get();
        $canReceive = CashSession::where('establishment_id', $request->user()->establishment_id)->where('device_id', $this->terminal($request)->id)
            ->where('operator_id', $request->user()->id)->where('state', 'open')->exists();
        if ($request->expectsJson()) {
            return response()->json(['sale' => $sale, 'balance_cents' => $sale->balance(), 'credit_cents' => $sale->credit()]);
        }
        // Equal split by people is a calculation over the open balance; each parcel is a normal payment of the same sale.
        $people = (int) $request->query('pessoas', 0);
        $split = $people >= 2 && $people <= 50 && $sale->balance() > 0 ? Money::split($sale->balance(), $people) : null;

        $prints = PrintJob::where('establishment_id', $request->user()->establishment_id)->where('document_type', 'sale_receipt')
            ->where('document_id', $sale->id)->orderBy('copy_number')->with('printer')->get();
        $printer = PrintQueue::printerFor(Device::find($this->terminal($request)->id));
        $invoices = Invoice::where('sale_id', $sale->id)->with(['credits', 'credited'])->orderBy('id')->get();
        $invoicePrints = PrintJob::where('establishment_id', $request->user()->establishment_id)->where('document_type', 'invoice')
            ->whereIn('document_id', $invoices->modelKeys())->orderBy('copy_number')->with('printer')->get()->groupBy('document_id');
        $currentInvoice = Invoices::current($sale->id);
        $invoiceProblem = $currentInvoice ? null : Invoices::blocked($sale->establishment_id);
        $invoicing = (bool) InvoiceSetting::where('establishment_id', $sale->establishment_id)->value('enabled');

        return view('pos.sale', compact('invoices', 'invoicePrints', 'currentInvoice', 'invoiceProblem', 'invoicing', 'sale', 'accounts', 'canReceive', 'adjustments', 'adjustmentLines', 'returned', 'correctableLines', 'people', 'split', 'prints', 'printer'));
    }

    public function pending(Request $request): mixed
    {
        $this->terminal($request);
        $payments = PaymentAttempt::where('establishment_id', $request->user()->establishment_id)->unresolved()
            ->with('account')->orderBy('id')->paginate(25);

        $refunds = PaymentRefund::where('establishment_id', $request->user()->establishment_id)->where('state', 'pending')->orderBy('id')->get();

        return view('pos.pending', compact('payments', 'refunds'));
    }

    public function command(Request $request, string $operation, CashRegister $cash, Orders $orders, Payments $payments, Corrections $corrections, Refunds $refunds, TableService $tables, Kitchen $kitchen, Channels $channels, Printing $printing, B2bCounter $b2b, Payouts $payouts, Invoices $invoices): mixed
    {
        $operations = [
            'open' => [$cash, 'open'], 'move' => [$cash, 'move'], 'count' => [$cash, 'count'],
            'submit-count' => [$cash, 'submitCount'], 'close' => [$cash, 'close'], 'recount' => [$cash, 'recount'],
            'order' => [$orders, 'create'], 'line' => [$orders, 'line'], 'remove-line' => [$orders, 'remove'],
            'refresh' => [$orders, 'refresh'], 'confirm' => [$orders, 'confirm'],
            'payment' => [$payments, 'record'], 'verify' => [$payments, 'verify'],
            'discount' => [$orders, 'discount'], 'adjust' => [$corrections, 'adjust'], 'reject-payment' => [$corrections, 'rejectPayment'],
            'refund' => [$refunds, 'request'], 'confirm-refund' => [$refunds, 'confirm'], 'void-refund' => [$refunds, 'void'], 'reauthorize-refund' => [$refunds, 'reauthorize'],
            'table-open' => [$tables, 'open'], 'table-add' => [$tables, 'addTable'], 'table-release' => [$tables, 'releaseTable'],
            'table-item' => [$tables, 'item'], 'table-cancel-item' => [$tables, 'cancelItem'], 'table-transfer' => [$tables, 'transfer'],
            'table-merge' => [$tables, 'merge'], 'table-sell' => [$tables, 'sell'], 'table-close' => [$tables, 'close'],
            'table-send' => [$tables, 'send'], 'kitchen-deliver' => [$kitchen, 'deliver'],
            'channel-open' => [$channels, 'open'], 'channel-update' => [$channels, 'update'], 'channel-pickup' => [$channels, 'pickup'],
            'channel-dispatch' => [$channels, 'dispatch'], 'channel-deliver' => [$channels, 'deliver'], 'channel-fail' => [$channels, 'fail'],
            'channel-cancel' => [$channels, 'cancel'], 'cash-transfer' => [$cash, 'transfer'], 'cash-transfer-resolve' => [$cash, 'resolveTransfer'], 'print' => [$printing, 'request'], 'print-result' => [$printing, 'result'],
            'drawer' => [$cash, 'drawer'], 'invoice' => [$invoices, 'issue'], 'invoice-replace' => [$invoices, 'replace'],
            'b2b-deposit' => [$b2b, 'deposit'], 'b2b-deposit-verify' => [$b2b, 'verifyDeposit'], 'b2b-deliver' => [$b2b, 'deliver'], 'b2b-dispatch' => [$b2b, 'dispatch'],
            'obligation-pay-cash' => [$payouts, 'payObligation'], 'obligation-payment-void-cash' => [$payouts, 'voidObligationPayment'], 'customer-credit-refund' => [$payouts, 'refundCredit'],
        ];
        abort_unless(isset($operations[$operation]), 404);
        try {
            $result = $operations[$operation]($request->user(), $this->terminal($request), $request->except(['_token', '_method']));
        } catch (ValidationException|HttpException $e) {
            Audit::record($request->user(), 'pos.operation.denied', context: ['source' => $operation, 'reason' => 'Operação recusada sem efeitos.']);
            throw $e;
        }
        if ($request->expectsJson()) {
            return response()->json($result);
        }
        if ($result['type'] === 'print_job' && isset($result['queued'])) {
            return redirect()->route('pos.sales.show', $result['sale_id'])->with('status', ($result['document_type'] === 'invoice' ? 'Fatura enviada' : 'Comprovativo enviado').' para a fila da impressora '.$result['printer'].'.');
        }
        if ($result['type'] === 'print_job') {
            return redirect()->route('pos.print', $result['id'])->with(isset($result['recorded']) ? ['status' => 'Resultado da impressão registado.'] : ['print_new' => $result['id']]);
        }
        if ($result['type'] === 'kitchen_ticket') {
            return redirect()->back()->with('status', 'Pedido de cozinha '.$result['number'].' entregue.');
        }
        $route = match ($result['type']) {
            'pos_order' => 'pos.orders.show', 'sale' => 'pos.sales.show', 'service_account' => 'pos.tables.show', 'b2b_order' => 'pos.b2b.show', default => 'pos.cash',
        };
        if ($operation === 'close') {
            return redirect()->route('pos.closures.show', $result['id']);
        }
        if (in_array($operation, ['obligation-pay-cash', 'obligation-payment-void-cash', 'customer-credit-refund'], true)) {
            return redirect()->route('pos.payouts')->with('status', match ($operation) {
                'obligation-pay-cash' => 'Pagamento de '.Money::display($result['amount_cents']).' registado; o dinheiro saiu desta sessão.',
                'obligation-payment-void-cash' => 'Pagamento anulado; o dinheiro voltou a esta sessão.',
                default => 'Devolução de '.Money::display($result['amount_cents']).' registada.',
            });
        }
        if (str_starts_with($operation, 'b2b-')) {
            return $this->b2bRedirect($operation, $result);
        }
        if ($operation === 'drawer') {
            return redirect()->route('pos.cash')->with('status', 'Gaveta aberta.');
        }
        $documents = array_filter([isset($result['invoice']) ? 'Fatura '.$result['invoice'].' emitida.' : null, isset($result['credit_note']) ? 'Nota de crédito '.$result['credit_note'].' emitida.' : null]);
        if ($documents) {
            return redirect()->route('pos.sales.show', $result['id'])->with('status', implode(' ', $documents));
        }

        return redirect()->route($route, $result['type'] === 'cash_session' ? [] : [$result['id']])
            ->with('status', isset($result['kitchen_ticket_id']) ? 'Enviado para a cozinha · pedido '.$result['number'].'.' : (($result['discount_invalidated'] ?? false) ? 'Pedido alterado. O desconto anterior foi retirado e precisa de nova autorização.' : (($result['state'] ?? '') === 'divergent' ? 'Recebimento preservado como divergência. Pode ser devolvido com autorização do gerente; a venda não recebeu uma segunda liquidação.' : 'Operação registada.')));
    }

    /** @param  array<string, mixed>  $result */
    private function b2bRedirect(string $operation, array $result): RedirectResponse
    {
        $money = fn (string $key) => Money::display((int) ($result[$key] ?? 0));
        if ($operation === 'b2b-deliver') {
            $status = 'Entrega registada: venda '.$money('total_cents').', sinal aplicado '.$money('allocated_cents').'. '.match (true) {
                $result['state'] === 'dispatched' && $result['credit_due_at'] !== null => 'Saldo '.$money('balance_cents').' a crédito até '.Carbon::parse($result['credit_due_at'])->format('d/m/Y').'; mercadoria entregue.',
                $result['state'] === 'dispatched' => 'Nada por pagar; mercadoria entregue.',
                default => 'Receba o saldo de '.$money('balance_cents').' e depois entregue a mercadoria na encomenda.',
            }.(isset($result['invoice']) ? ' Fatura '.$result['invoice'].' emitida.' : '');

            return redirect()->route('pos.sales.show', $result['id'])->with('status', $status);
        }
        $status = match ($operation) {
            'b2b-deposit' => $result['state'] === 'pending' ? 'Sinal digital registado, por confirmar.' : 'Sinal de '.$money('amount_cents').' recebido como crédito do cliente.',
            'b2b-deposit-verify' => 'Sinal confirmado.',
            default => 'Mercadoria entregue.',
        };

        return redirect()->route('pos.b2b.show', $result['b2b_order_id'] ?? $result['id'])->with('status', $status);
    }
}
