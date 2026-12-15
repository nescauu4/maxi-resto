<?php

namespace App\Http\Controllers\Mvl;

use App\Actions\Mvl\Customer;
use App\Http\Controllers\Controller;
use App\Models\QrCall;
use App\Models\QrOrder;
use App\Models\QrSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Customer at the table (MVL-B), without a login: the QR starts a session on this phone only. The pages show the menu
 * and the customer's own orders; never the table bill, other customers' orders or staff operations (RN-20, TS-28).
 */
final class CustomerController extends Controller
{
    /** Session cookie lifetime in minutes; the session itself ends earlier when the table service ends. */
    private const COOKIE_MINUTES = 720;

    public function scan(Request $request, string $token, Customer $customer): mixed
    {
        $table = Customer::table($token);
        if (! $table) {
            return response()->view('cliente.none', ['message' => 'Este código QR não é válido ou foi desativado. Peça ajuda ao garçom.'], 404);
        }
        try {
            [, $newToken] = $customer->start($table, $request->cookie(Customer::COOKIE));
        } catch (HttpException $e) {
            return response()->view('cliente.none', ['message' => $e->getMessage()], $e->getStatusCode());
        }
        $response = redirect()->route('cliente.index');

        return $newToken ? $response->withCookie(Cookie::make(Customer::COOKIE, $newToken, self::COOKIE_MINUTES, null, null, $request->isSecure(), true, false, 'lax')) : $response;
    }

    public function index(Request $request, Customer $customer): mixed
    {
        [$session, $message] = $this->session($request, $customer);
        if (! $session) {
            return response()->view('cliente.none', ['message' => $message])->withCookie(Cookie::forget(Customer::COOKIE));
        }
        $menu = Customer::menu($session->establishment_id);

        return view('cliente.menu', ['session' => $session, 'menu' => $menu] + $this->state($session));
    }

    /** The customer's own orders, polled by the phone. */
    public function live(Request $request, Customer $customer): mixed
    {
        [$session, $message] = $this->session($request, $customer);

        return $session ? view('cliente.orders', $this->state($session)) : view('cliente.ended', ['message' => $message]);
    }

    public function review(Request $request, Customer $customer): mixed
    {
        [$session, $message] = $this->session($request, $customer);
        if (! $session) {
            return redirect()->route('cliente.index');
        }
        $lines = $customer->lines($session, $request->only('items'));

        return view('cliente.review', ['session' => $session, 'lines' => $lines, 'changed' => false, 'commandKey' => (string) Str::uuid()]);
    }

    public function store(Request $request, Customer $customer): mixed
    {
        [$session] = $this->session($request, $customer);
        if (! $session) {
            return redirect()->route('cliente.index');
        }
        try {
            $result = $customer->submit($session, $request->only(['items', 'command_key']));
        } catch (HttpException $e) {
            return redirect()->route('cliente.index')->with('error', $e->getMessage());
        }
        if (! $result['order']) {
            return response()->view('cliente.review', ['session' => $session, 'lines' => $result['lines'], 'changed' => true, 'commandKey' => (string) Str::uuid()], 409);
        }

        return redirect()->route('cliente.index')->with('status', 'Pedido '.$result['order']->reference().' enviado. Aguarda a aprovação do garçom: ainda não foi para a cozinha.');
    }

    public function answer(Request $request, int $id, string $answer, Customer $customer): mixed
    {
        [$session] = $this->session($request, $customer);
        if (! $session) {
            return redirect()->route('cliente.index');
        }
        try {
            $order = $answer === 'aceitar' ? $customer->accept($session, $id, $request->only('version')) : $customer->withdraw($session, $id, $request->only('version'));
        } catch (HttpException $e) {
            if ($e->getStatusCode() === 404) {
                throw $e;
            }

            return redirect()->route('cliente.index')->with('error', $e->getMessage());
        }

        return redirect()->route('cliente.index')->with('status', $answer === 'aceitar'
            ? 'Novos preços aceites. O pedido '.$order->reference().' voltou a aguardar a aprovação do garçom.'
            : 'Pedido '.$order->reference().' retirado.');
    }

    /** «Chamar o garçom» / «Pedir a conta» (MVL-C). Repeating while a call is active returns the same call. */
    public function call(Request $request, string $kind, Customer $customer): mixed
    {
        [$session] = $this->session($request, $customer);
        if (! $session) {
            return redirect()->route('cliente.index');
        }
        try {
            $result = $customer->call($session, $kind === 'conta' ? 'bill' : 'waiter');
        } catch (HttpException $e) {
            return redirect()->route('cliente.index')->with('error', $e->getMessage());
        }

        return redirect()->route('cliente.index')->with('status', $result['repeated']
            ? ($kind === 'conta' ? 'O pedido de conta já tinha sido feito e continua ativo.' : 'A chamada já tinha sido feita e continua ativa.').' Não é preciso repetir.'
            : ($kind === 'conta' ? 'Conta pedida. Um garçom vem à mesa; o pagamento é feito no caixa.' : 'Garçom chamado. Vai ver aqui quando alguém aceitar.'));
    }

    public function cancelCall(Request $request, int $id, Customer $customer): mixed
    {
        [$session] = $this->session($request, $customer);
        if (! $session) {
            return redirect()->route('cliente.index');
        }
        try {
            $customer->cancelCall($session, $id, $request->only('version'));
        } catch (HttpException $e) {
            if ($e->getStatusCode() === 404) {
                throw $e;
            }

            return redirect()->route('cliente.index')->with('error', $e->getMessage());
        }

        return redirect()->route('cliente.index')->with('status', 'Chamada cancelada.');
    }

    /** @return array{orders: mixed, calls: mixed} */
    private function state(QrSession $session): array
    {
        $calls = QrCall::where('qr_session_id', $session->id)->where(fn ($query) => $query->whereIn('state', QrCall::ACTIVE)
            ->orWhere('created_at', '>', now()->subMinutes(30)))->orderByDesc('id')->get()->unique('kind')->values();

        return ['orders' => $this->orders($session), 'calls' => $calls];
    }

    /** @return array{0: ?QrSession, 1: string} */
    private function session(Request $request, Customer $customer): array
    {
        $session = $customer->session($request->cookie(Customer::COOKIE));
        if (! $session) {
            return [null, 'Leia o código QR da sua mesa para ver o menu e fazer pedidos.'];
        }
        $reason = $customer->ended($session);

        return $reason ? [null, (QrSession::CLOSED_REASONS[$reason] ?? 'A sessão terminou.').' Para pedir outra vez, leia o código QR da mesa.'] : [$session->load('table'), ''];
    }

    private function orders(QrSession $session): mixed
    {
        return QrOrder::where('qr_session_id', $session->id)->with(['lines', 'ticket'])->orderByDesc('id')->limit(30)->get();
    }
}
