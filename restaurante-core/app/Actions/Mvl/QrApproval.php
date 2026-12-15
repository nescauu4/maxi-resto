<?php

namespace App\Actions\Mvl;

use App\Actions\Pos\Catalog;
use App\Actions\Pos\ExecuteCommand;
use App\Actions\Pos\Orders;
use App\Actions\Pos\TableService;
use App\Models\QrOrder;
use App\Models\QrSession;
use App\Models\ServiceAccount;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

/**
 * Staff answer to a QR order (MVL-03, OP-02, TS-25 to TS-27). Approving is one transaction: the order becomes items of
 * the table service and one kitchen ticket. Two approvals of the same order give one ticket; a price changed since the
 * customer sent the order goes back to the customer instead of being approved silently (RN-21).
 */
final class QrApproval
{
    public function __construct(private ExecuteCommand $commands, private TableService $tables, private Orders $orders, private Customer $customer) {}

    public function approve(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'orders.qr.approve', 'mvl.qr.approved', $data, function (int $command) use ($actor, $data) {
            [$session, $order] = $this->order($actor, $data);
            if ($this->customer->ended($session)) {
                return ['type' => 'qr_order', 'id' => $order->id, 'state' => 'expired'];
            }
            abort_unless($order->state === 'pending', 409, $order->state === 'review'
                ? 'O preço mudou: este pedido aguarda que o cliente aceite os novos valores.'
                : $this->answered($order));
            ExecuteCommand::version($order, $data);
            $products = [];
            $changed = false;
            foreach ($order->lines as $line) {
                $product = $this->orders->product($actor, $line->product_id);
                $price = Catalog::currentPrice($product);
                abort_unless($price, 409, $line->name.' já não tem preço em vigor. Recuse o pedido com o motivo.');
                $products[$line->id] = $product;
                if ((int) $price->version !== $line->price_version) {
                    $changed = true;
                    $line->update(['previous_unit_price' => $line->unit_price, 'unit_price' => $price->unit_price, 'price_version' => $price->version,
                        'product_version' => $product->version, 'total_cents' => Money::line((string) $line->quantity, $price->unit_price)]);
                }
            }
            if ($changed) {
                $order->update(['state' => 'review', 'review_at' => now(), 'total_cents' => $order->lines()->sum('total_cents'), 'version' => $order->version + 1]);

                return ['type' => 'qr_order', 'id' => $order->id, 'state' => 'review', 'total_cents' => $order->total_cents];
            }
            $account = $this->account($actor, $session);
            $portions = $order->lines->map(function ($line) use ($actor, $account, $products) {
                $item = $this->tables->addItem($actor, $account, $products[$line->id], $line->only(['name', 'unit', 'quantity', 'unit_price',
                    'price_version', 'product_version', 'total_cents']), $line->note);
                $line->update(['service_item_id' => $item->id]);

                return ['item' => $item, 'quantity' => (string) $line->quantity];
            });
            $ticket = $this->tables->dispatch($actor, $command, $account, $portions);
            $this->tables->touch($account);
            if (! $session->service_account_id) {
                $session->update(['service_account_id' => $account->id, 'linked_at' => now()]);
            }
            $order->update(['state' => 'approved', 'service_account_id' => $account->id, 'kitchen_ticket_id' => $ticket->id,
                'decided_by' => $actor->id, 'decided_at' => now(), 'version' => $order->version + 1]);

            return ['type' => 'qr_order', 'id' => $order->id, 'state' => 'approved', 'service_account_id' => $account->id,
                'kitchen_ticket_id' => $ticket->id, 'number' => $ticket->number, 'total_cents' => $order->total_cents];
        });
    }

    /** Refusing an order needs a reason the customer can read; nothing is charged (MVL-03). */
    public function reject(User $actor, array $data): array
    {
        return $this->commands->run($actor, null, 'orders.qr.approve', 'mvl.qr.rejected', $data, function () use ($actor, $data) {
            Validator::make($data, ['reason' => ['required', 'string', 'min:3', 'max:300']], [], ['reason' => 'motivo'])->validate();
            [, $order] = $this->order($actor, $data);
            abort_unless(in_array($order->state, QrOrder::AWAITING, true), 409, $this->answered($order));
            ExecuteCommand::version($order, $data);
            $order->update(['state' => 'rejected', 'reject_reason' => trim($data['reason']), 'decided_by' => $actor->id, 'decided_at' => now(),
                'version' => $order->version + 1]);

            return ['type' => 'qr_order', 'id' => $order->id, 'state' => 'rejected', 'reason' => $order->reject_reason];
        });
    }

    /**
     * Orders waiting for staff, oldest first. Orders of sessions that ended meanwhile expire here and leave the list.
     *
     * @param  list<int>|null  $tables
     * @return Collection<int, QrOrder>
     */
    public function awaiting(int $establishment, ?array $tables = null): Collection
    {
        $orders = QrOrder::where('establishment_id', $establishment)->whereIn('state', QrOrder::AWAITING)
            ->when($tables !== null, fn ($query) => $query->whereIn('restaurant_table_id', $tables))
            ->with(['lines', 'session', 'table'])->orderBy('id')->get();
        $ended = $orders->pluck('session')->unique('id')->filter(fn (QrSession $session) => $this->customer->ended($session) !== null)->pluck('id');

        return $orders->reject(fn (QrOrder $order) => $ended->contains($order->qr_session_id))->values();
    }

    /**
     * The order of this restaurant, with its session locked first (the customer's writes take the same lock). The version
     * is checked after the state by each operation.
     *
     * @return array{0: QrSession, 1: QrOrder}
     */
    private function order(User $actor, array $data): array
    {
        Validator::make($data, ['qr_order_id' => ['required', 'integer']])->validate();
        $order = QrOrder::where('establishment_id', $actor->establishment_id)->findOrFail($data['qr_order_id']);
        $session = QrSession::whereKey($order->qr_session_id)->lockForUpdate()->firstOrFail();
        $order = QrOrder::whereKey($order->id)->lockForUpdate()->with(['lines', 'decider'])->firstOrFail();

        return [$session, $order];
    }

    /** What a second waiter on an old screen sees: the current state and who answered (TS-26). */
    private function answered(QrOrder $order): string
    {
        return match ($order->state) {
            'approved' => 'Este pedido já foi aprovado por '.$order->decider?->name.'.',
            'rejected' => 'Este pedido já foi recusado por '.$order->decider?->name.'.',
            'withdrawn' => 'O cliente retirou este pedido.',
            default => 'Este pedido terminou com a sessão do cliente.',
        };
    }

    /** The service of the session; for its first order, the table's open service or a new one on that table. */
    private function account(User $actor, QrSession $session): ServiceAccount
    {
        if ($session->service_account_id) {
            return ServiceAccount::whereKey($session->service_account_id)->firstOrFail();
        }
        $open = Staff::openAccount($actor->establishment_id, $session->restaurant_table_id);

        return $open ? ServiceAccount::findOrFail($open) : $this->tables->openFor($actor, collect([$session->table()->with('hall')->firstOrFail()]));
    }
}
