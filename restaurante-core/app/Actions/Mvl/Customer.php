<?php

namespace App\Actions\Mvl;

use App\Actions\Pos\Catalog;
use App\Actions\Pos\Orders;
use App\Models\Product;
use App\Models\QrCall;
use App\Models\QrOrder;
use App\Models\QrOrderLine;
use App\Models\QrSession;
use App\Models\RestaurantTable;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Customer at a table through its QR (MVL-B: MVL-02, MVL-03, OP-02, PR-19, RN-20, RN-21). The QR names the table; each
 * phone gets its own session, sees only its own orders and never the table bill. An order waits for staff; nothing
 * here reaches the kitchen, the table service or a payment.
 */
final class Customer
{
    public const COOKIE = 'mesa_sessao';

    /** A session not yet confirmed by an approved order ends after this many hours (proposal, DEC-016). */
    public const UNLINKED_HOURS = 3;

    public const MAX_AWAITING = 3;

    public const MAX_LINES = 20;

    public const MAX_QUANTITY = 50;

    /** Open sessions not yet confirmed per table; more means someone is abusing the QR (proposal, DEC-016). */
    public const MAX_OPEN_SESSIONS = 30;

    /** Calls a phone can make in one hour, counting cancelled ones (proposal, DEC-017). */
    public const MAX_CALLS_PER_HOUR = 10;

    private const CODE_ALPHABET = 'ACDEFHJKMNPRTUVWXY3479';

    public function __construct(private Orders $orders) {}

    /** Table for a scanned QR token: unknown, revoked or inactive gives null. */
    public static function table(string $token): ?RestaurantTable
    {
        if (strlen($token) < 32 || strlen($token) > 80) {
            return null;
        }
        $table = RestaurantTable::where('qr_token_hash', hash('sha256', $token))->with('hall')->first();

        return $table && $table->active && $table->hall?->active ? $table : null;
    }

    /**
     * Reading the QR: keeps the phone's session at this table, or starts a new one (new token for the cookie).
     *
     * @return array{0: QrSession, 1: ?string}
     */
    public function start(RestaurantTable $table, ?string $token): array
    {
        $current = $token ? $this->session($token) : null;
        if ($current && ! $this->ended($current) && $current->restaurant_table_id === $table->id) {
            return [$current, null];
        }

        return DB::transaction(function () use ($table) {
            RestaurantTable::whereKey($table->id)->lockForUpdate()->firstOrFail();
            $open = QrSession::where('restaurant_table_id', $table->id)->whereNull('closed_at')->whereNull('service_account_id')
                ->where('expires_at', '>', now())->count();
            abort_if($open >= self::MAX_OPEN_SESSIONS, 429, 'Há demasiadas sessões abertas nesta mesa. Peça ajuda ao garçom.');
            $token = Str::random(48);
            $assignments = DB::table('service_account_tables')->where('restaurant_table_id', $table->id);
            $since = (clone $assignments)->whereNull('released_at')->value('id') ?? ((int) $assignments->max('id') + 1);
            $session = QrSession::create(['establishment_id' => $table->establishment_id, 'restaurant_table_id' => $table->id, 'since_assignment_id' => $since,
                'token_hash' => hash('sha256', $token), 'code' => self::code(), 'created_at' => now(), 'last_seen_at' => now(),
                'expires_at' => now()->addHours(self::UNLINKED_HOURS)]);

            return [$session, $token];
        });
    }

    /** Session named by the phone's cookie, whatever its state. */
    public function session(?string $token): ?QrSession
    {
        return is_string($token) && $token !== '' ? QrSession::where('token_hash', hash('sha256', $token))->first() : null;
    }

    /**
     * Why the session can no longer order or read its orders, or null while it is valid. A session that has just ended
     * is closed here and its orders still waiting expire (TS-29).
     */
    public function ended(QrSession $session): ?string
    {
        if ($session->closed_at) {
            return $session->closed_reason;
        }
        $reason = null;
        if ($session->service_account_id) {
            if ($session->account()->value('state') !== 'open') {
                $reason = 'account_closed';
            }
        } elseif ($session->expires_at->isPast()) {
            $reason = 'expired';
        } elseif (DB::table('service_account_tables')->where('restaurant_table_id', $session->restaurant_table_id)->where('id', '>=', $session->since_assignment_id)->whereNotNull('released_at')->exists()) {
            $reason = 'table_released';
        }
        if ($reason) {
            $this->close($session, $reason);
        } elseif ($session->last_seen_at->lt(now()->subMinute())) {
            $session->update(['last_seen_at' => now()]);
        }

        return $reason;
    }

    public function close(QrSession $session, string $reason): void
    {
        DB::transaction(function () use ($session, $reason) {
            $locked = QrSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($locked->closed_at) {
                return;
            }
            $locked->update(['closed_at' => now(), 'closed_reason' => $reason]);
            QrOrder::where('qr_session_id', $session->id)->whereIn('state', QrOrder::AWAITING)
                ->update(['state' => 'expired', 'version' => DB::raw('version + 1')]);
            QrCall::where('qr_session_id', $session->id)->whereIn('state', QrCall::ACTIVE)
                ->update(['state' => 'expired', 'version' => DB::raw('version + 1')]);
            $session->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /** Products the customer can order now: active, sold at the POS, with a price in force. */
    public static function menu(int $establishment): Collection
    {
        return Product::where('establishment_id', $establishment)->where('active', true)->where('pos_enabled', true)
            ->whereHas('category', fn ($query) => $query->where('active', true))->with('category')->orderBy('name')->get()
            ->map(fn (Product $product) => ['product' => $product, 'price' => Catalog::currentPrice($product)])
            ->filter(fn ($entry) => $entry['price'] !== null)->groupBy(fn ($entry) => $entry['product']->category->name)->sortKeys();
    }

    /**
     * Chosen products with today's catalogue price. Each entry also says whether the price differs from the one the
     * customer saw (price_version sent back by the review page).
     *
     * @return Collection<int, array{product: Product, snapshot: array<string, mixed>, note: ?string, changed: bool}>
     */
    public function lines(QrSession $session, array $data): Collection
    {
        Validator::make($data, ['items' => ['required', 'array'], 'items.*' => ['array'], 'items.*.quantity' => ['nullable', 'string', 'max:12'],
            'items.*.note' => ['nullable', 'string', 'max:300'], 'items.*.price_version' => ['nullable', 'integer']],
            ['items.required' => 'Escolha pelo menos um produto.'])->validate();
        $chosen = collect($data['items'])->filter(fn ($item) => is_array($item) && trim((string) ($item['quantity'] ?? '')) !== ''
            && ! preg_match('/^\s*0*([.,]0*)?\s*$/', (string) $item['quantity']));
        if ($chosen->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Escolha pelo menos um produto.']);
        }
        if ($chosen->count() > self::MAX_LINES) {
            throw ValidationException::withMessages(['items' => 'No máximo '.self::MAX_LINES.' produtos diferentes por pedido.']);
        }

        return $chosen->map(function (array $item, $id) use ($session) {
            $product = Product::where('establishment_id', $session->establishment_id)->with('category')->find(is_numeric($id) ? (int) $id : 0);
            if (! $product || ! $product->active || ! $product->pos_enabled || ! $product->category->active) {
                throw ValidationException::withMessages(['items' => 'Um dos produtos escolhidos deixou de estar disponível. Reveja o pedido.']);
            }
            $field = 'items.'.$product->id.'.quantity';
            $quantity = Orders::quantity($product->base_unit, $item['quantity'], $field);
            if (BigDecimal::of($quantity)->isGreaterThan(self::MAX_QUANTITY)) {
                throw ValidationException::withMessages([$field => 'No máximo '.self::MAX_QUANTITY.' de '.$product->name.' por pedido. Para mais, fale com o garçom.']);
            }
            $price = Catalog::currentPrice($product);
            if (! $price) {
                throw ValidationException::withMessages(['items' => $product->name.' deixou de estar disponível. Reveja o pedido.']);
            }
            $snapshot = $this->orders->snapshot($product, $quantity);
            $seen = $item['price_version'] ?? null;

            return ['product' => $product, 'snapshot' => $snapshot, 'note' => filled($item['note'] ?? null) ? trim($item['note']) : null,
                'changed' => $seen !== null && (int) $seen !== (int) $snapshot['price_version']];
        })->values();
    }

    /**
     * Sends the reviewed order. Repeating the same attempt (command_key) returns the same order. If a price changed since
     * the review, nothing is created and the new lines come back to be reviewed again (RN-21).
     *
     * @return array{order: ?QrOrder, lines: Collection<int, array<string, mixed>>}
     */
    public function submit(QrSession $session, array $data): array
    {
        Validator::make($data, ['command_key' => ['required', 'uuid']])->validate();

        return DB::transaction(function () use ($session, $data) {
            $session = $this->locked($session);
            $prior = QrOrder::where('qr_session_id', $session->id)->where('command_key', $data['command_key'])->first();
            if ($prior) {
                return ['order' => $prior, 'lines' => collect()];
            }
            $awaiting = QrOrder::where('qr_session_id', $session->id)->whereIn('state', QrOrder::AWAITING)->count();
            abort_if($awaiting >= self::MAX_AWAITING, 429, 'Já tem '.self::MAX_AWAITING.' pedidos à espera de aprovação. Aguarde a resposta do garçom.');
            $lines = $this->lines($session, $data);
            if ($lines->contains('changed', true)) {
                return ['order' => null, 'lines' => $lines];
            }
            $total = $lines->sum(fn ($line) => $line['snapshot']['total_cents']);
            abort_if($total > Money::MAX_CENTS, 422, 'O total excede o limite.');
            $order = QrOrder::create(['establishment_id' => $session->establishment_id, 'qr_session_id' => $session->id,
                'restaurant_table_id' => $session->restaurant_table_id, 'command_key' => $data['command_key'], 'state' => 'pending',
                'total_cents' => $total, 'version' => 1, 'submitted_at' => now()]);
            foreach ($lines as $line) {
                QrOrderLine::create(collect($line['snapshot'])->only(['name', 'unit', 'quantity', 'unit_price', 'price_version', 'product_version', 'total_cents'])->all()
                    + ['establishment_id' => $session->establishment_id, 'qr_order_id' => $order->id, 'product_id' => $line['product']->id, 'note' => $line['note']]);
            }
            $this->audit($session, 'mvl.qr.order.submitted', $order, ['total_cents' => $total, 'lines' => $lines->count()]);

            return ['order' => $order, 'lines' => collect()];
        });
    }

    /** The customer accepts the new prices of an order under review; it goes back to staff (RN-21, TS-27). */
    public function accept(QrSession $session, int $id, array $data): QrOrder
    {
        return DB::transaction(function () use ($session, $id, $data) {
            $session = $this->locked($session);
            $order = $this->own($session, $id, $data);
            abort_unless($order->state === 'review', 409, 'Este pedido já não aguarda a sua confirmação.');
            $order->update(['state' => 'pending', 'version' => $order->version + 1]);
            $this->audit($session, 'mvl.qr.order.accepted', $order, ['total_cents' => $order->total_cents]);

            return $order;
        });
    }

    /** The customer withdraws an order that staff has not approved yet (MVL-03). */
    public function withdraw(QrSession $session, int $id, array $data): QrOrder
    {
        return DB::transaction(function () use ($session, $id, $data) {
            $session = $this->locked($session);
            $order = $this->own($session, $id, $data);
            abort_unless(in_array($order->state, QrOrder::AWAITING, true), 409, 'Este pedido já foi respondido e não pode ser retirado. Fale com o garçom.');
            $order->update(['state' => 'withdrawn', 'version' => $order->version + 1]);
            $this->audit($session, 'mvl.qr.order.withdrawn', $order, []);

            return $order;
        });
    }

    /**
     * «Chamar o garçom» or «Pedir a conta» (OP-03, MVL-04). While a call of the same kind is still open or accepted,
     * repeating returns it instead of calling the team again (AC-18, TS-30).
     *
     * @return array{call: QrCall, repeated: bool}
     */
    public function call(QrSession $session, string $kind): array
    {
        abort_unless(isset(QrCall::KINDS[$kind]), 404);

        return DB::transaction(function () use ($session, $kind) {
            $session = $this->locked($session);
            $active = QrCall::where('qr_session_id', $session->id)->where('kind', $kind)->whereIn('state', QrCall::ACTIVE)->first();
            if ($active) {
                return ['call' => $active, 'repeated' => true];
            }
            $recent = QrCall::where('qr_session_id', $session->id)->where('created_at', '>', now()->subHour())->count();
            abort_if($recent >= self::MAX_CALLS_PER_HOUR, 429, 'Já fez muitas chamadas nesta hora. Faça sinal a um garçom ou dirija-se ao balcão.');
            $call = QrCall::create(['establishment_id' => $session->establishment_id, 'qr_session_id' => $session->id,
                'restaurant_table_id' => $session->restaurant_table_id, 'service_account_id' => $session->service_account_id,
                'kind' => $kind, 'state' => 'open', 'version' => 1, 'created_at' => now()]);
            $this->auditCall($session, 'mvl.qr.call.created', $call);

            return ['call' => $call, 'repeated' => false];
        });
    }

    /** The customer cancels a call nobody accepted yet; an accepted one stays in the history (MVL-04). */
    public function cancelCall(QrSession $session, int $id, array $data): QrCall
    {
        return DB::transaction(function () use ($session, $id, $data) {
            $session = $this->locked($session);
            $call = QrCall::where('qr_session_id', $session->id)->whereKey($id)->lockForUpdate()->firstOrFail();
            Validator::make($data, ['version' => ['required', 'integer', 'min:1']])->validate();
            abort_unless((int) $data['version'] === $call->version, 409, 'A chamada mudou entretanto. Veja o estado atualizado.');
            abort_unless($call->state === 'open', 409, $call->state === 'accepted' ? 'Um garçom já aceitou a chamada e vem a caminho.' : 'Esta chamada já terminou.');
            $call->update(['state' => 'cancelled', 'cancelled_at' => now(), 'version' => $call->version + 1]);
            $this->auditCall($session, 'mvl.qr.call.cancelled', $call);

            return $call;
        });
    }

    private function auditCall(QrSession $session, string $action, QrCall $call): void
    {
        DB::table('audit_events')->insert(['establishment_id' => $session->establishment_id, 'actor_id' => null, 'action' => $action,
            'target_type' => 'qr_call', 'target_id' => $call->id, 'created_at' => now(),
            'context' => json_encode(['qr_session_id' => $session->id, 'table_id' => $session->restaurant_table_id, 'kind' => $call->kind, 'state' => $call->state], JSON_THROW_ON_ERROR)]);
    }

    /** Only the session's own order; any other id is simply not found (TS-28). */
    private function own(QrSession $session, int $id, array $data): QrOrder
    {
        $order = QrOrder::where('qr_session_id', $session->id)->whereKey($id)->lockForUpdate()->firstOrFail();
        Validator::make($data, ['version' => ['required', 'integer', 'min:1']])->validate();
        abort_unless((int) $data['version'] === $order->version, 409, 'O pedido mudou entretanto. Veja o estado atualizado.');

        return $order;
    }

    /** Locks the session (customer writes) and refuses an ended one. Staff approvals take the same lock. */
    private function locked(QrSession $session): QrSession
    {
        $locked = QrSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
        abort_if($locked->closed_at !== null, 410, QrSession::CLOSED_REASONS[$locked->closed_reason] ?? 'A sessão terminou.');

        return $locked;
    }

    private function audit(QrSession $session, string $action, QrOrder $order, array $context): void
    {
        DB::table('audit_events')->insert(['establishment_id' => $session->establishment_id, 'actor_id' => null, 'action' => $action,
            'target_type' => 'qr_order', 'target_id' => $order->id, 'created_at' => now(),
            'context' => json_encode(['qr_session_id' => $session->id, 'table_id' => $session->restaurant_table_id, 'state' => $order->state] + $context, JSON_THROW_ON_ERROR)]);
    }

    private static function code(): string
    {
        $code = '';
        for ($i = 0; $i < 4; $i++) {
            $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        return $code;
    }
}
