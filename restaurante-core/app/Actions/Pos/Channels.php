<?php

namespace App\Actions\Pos;

use App\Actions\Erp\Consumption;
use App\Models\DeliveryZone;
use App\Models\KitchenTicket;
use App\Models\Sale;
use App\Models\ServiceAccount;
use App\Models\ServiceItem;
use App\Models\User;
use App\Support\Money;
use App\Support\PosTerminal;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Takeaway and delivery (POS-07, PR-14). Orders reuse the service account: items, kitchen, sales,
 * payments, corrections and refunds work as for tables. Payment comes before pickup or dispatch:
 * cash on delivery stays disabled until its own flow is approved.
 */
final class Channels
{
    public function __construct(private ExecuteCommand $commands, private TableService $tables, private ManagerApproval $approval, private Consumption $consumption) {}

    public function open(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.channel.opened', $data, function () use ($actor, $data) {
            Validator::make($data, ['channel' => ['required', Rule::in(['takeaway', 'delivery'])]])->validate();
            $details = $this->details($actor, $data['channel'], $data);
            $account = ServiceAccount::create($details + ['establishment_id' => $actor->establishment_id, 'channel' => $data['channel'],
                'opened_by' => $actor->id, 'state' => 'open', 'version' => 1, 'opened_at' => now()]);
            $fee = $account->channel === 'delivery' ? $this->fee($actor, $account) : null;

            return ['type' => 'service_account', 'id' => $account->id, 'channel' => $account->channel, 'reference' => $account->reference().$account->id,
                'delivery_zone_id' => $account->delivery_zone_id, 'fee_cents' => $fee?->total_cents];
        });
    }

    /** Customer data, zone and forecast; a zone change replaces an unsold fee and keeps the old one as cancelled. */
    public function update(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.channel.updated', $data, function (int $command) use ($actor, $data) {
            $account = $this->tables->account($actor, $data);
            abort_if($account->channel === 'table', 409, 'Os dados de cliente são só para takeaway e entregas.');
            $before = $account->only(['customer_name', 'contact', 'address', 'delivery_zone_id', 'instructions', 'expected_at', 'courier']);
            $account->fill($this->details($actor, $account->channel, $data));
            $fee = null;
            if ($account->channel === 'delivery' && $account->isDirty('delivery_zone_id')) {
                foreach ($account->items()->where('kind', 'delivery_fee')->get() as $old) {
                    abort_if(BigDecimal::of($old->sold_quantity)->isPositive(), 409, 'A taxa de entrega já foi cobrada. Corrija a venda antes de mudar a zona.');
                    if (! $old->remaining()->isPositive()) {
                        continue;
                    }
                    $old->cancelled_quantity = $old->quantity;
                    $old->save();
                    DB::table('service_item_cancellations')->insert(['establishment_id' => $actor->establishment_id, 'service_item_id' => $old->id,
                        'actor_id' => $actor->id, 'command_id' => $command, 'quantity' => $old->quantity, 'sent_quantity' => 0,
                        'physical_state' => 'not_used', 'destination' => 'Zona de entrega alterada', 'created_at' => now()]);
                }
                $fee = $this->fee($actor, $account);
            }
            $account->version++;
            $account->save();

            return ['type' => 'service_account', 'id' => $account->id, 'before' => $before, 'delivery_zone_id' => $account->delivery_zone_id,
                'fee_cents' => $fee?->total_cents];
        });
    }

    public function pickup(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.channel.picked_up', $data, function (int $command) use ($actor, $data) {
            $account = $this->ready($actor, $data, 'takeaway');
            $this->handOver($actor, $command, $account, $data);
            $account->update(['fulfilment' => 'picked_up', 'fulfilled_by' => $actor->id, 'fulfilled_at' => now(),
                'state' => 'closed', 'closed_by' => $actor->id, 'closed_at' => now(), 'version' => $account->version + 1]);

            return ['type' => 'service_account', 'id' => $account->id, 'fulfilment' => 'picked_up'];
        });
    }

    public function dispatch(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.channel.dispatched', $data, function (int $command) use ($actor, $data) {
            $account = $this->ready($actor, $data, 'delivery');
            $courier = Validator::make($data, ['courier' => ['required', 'string', 'max:120']], [], ['courier' => 'responsável pela entrega'])->validate()['courier'];
            $this->handOver($actor, $command, $account, $data);
            $account->update(['fulfilment' => 'dispatched', 'courier' => $courier, 'dispatched_by' => $actor->id, 'dispatched_at' => now(),
                'version' => $account->version + 1]);

            return ['type' => 'service_account', 'id' => $account->id, 'fulfilment' => 'dispatched', 'courier' => $courier];
        });
    }

    public function deliver(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.channel.delivered', $data, function () use ($actor, $data) {
            $account = $this->dispatched($actor, $data);
            $account->update(['fulfilment' => 'delivered', 'fulfilled_by' => $actor->id, 'fulfilled_at' => now(),
                'state' => 'closed', 'closed_by' => $actor->id, 'closed_at' => now(), 'version' => $account->version + 1]);

            return ['type' => 'service_account', 'id' => $account->id, 'fulfilment' => 'delivered'];
        });
    }

    /** «Falhou» records the fact only: no automatic refund and no stock return (POS-07). */
    public function fail(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.channel.failed', $data, function () use ($actor, $data) {
            $account = $this->dispatched($actor, $data);
            $reason = Validator::make($data, ['failure_reason' => ['required', 'string', 'min:5', 'max:300']], [], ['failure_reason' => 'motivo'])->validate()['failure_reason'];
            $account->update(['fulfilment' => 'failed', 'failure_reason' => $reason, 'fulfilled_by' => $actor->id, 'fulfilled_at' => now(),
                'state' => 'closed', 'closed_by' => $actor->id, 'closed_at' => now(), 'version' => $account->version + 1]);

            return ['type' => 'service_account', 'id' => $account->id, 'fulfilment' => 'failed', 'reason' => $reason];
        });
    }

    /** Cancels a takeaway/delivery order before it leaves; money already received must be returned on the sale first. */
    public function cancel(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->commands->run($actor, $terminal, 'orders.create', 'pos.channel.cancelled', $data, function (int $command) use ($actor, $data) {
            $account = $this->tables->account($actor, $data);
            abort_if($account->channel === 'table', 409, 'Para mesas, cancele os itens e encerre o atendimento.');
            Validator::make($data, ['physical_state' => ['required', Rule::in(['not_used', 'used'])],
                'destination' => ['required_if:physical_state,used', 'nullable', 'string', 'max:300']])->validate();
            $sales = Sale::where('service_account_id', $account->id)->get();
            abort_unless($sales->every(fn (Sale $sale) => $sale->netTotal() === 0) && $this->tables->settled($account), 409,
                'Este pedido já tem valores cobrados. Faça a devolução e o reembolso na venda antes de cancelar.');
            $this->approval->consume($actor, $command, 'service_order_cancel', ['account_id' => $account->id, 'version' => $account->version,
                'physical_state' => $data['physical_state']], $data, 'sales.reverse.approve');
            $cancelled = $this->tables->cancelRemaining($actor, $command, $account, $data['physical_state'], $data['destination'] ?? null);
            $account->update(['fulfilment' => 'cancelled', 'fulfilled_by' => $actor->id, 'fulfilled_at' => now(),
                'state' => 'closed', 'closed_by' => $actor->id, 'closed_at' => now(), 'version' => $account->version + 1]);

            return ['type' => 'service_account', 'id' => $account->id, 'fulfilment' => 'cancelled', 'cancelled' => $cancelled];
        });
    }

    /** @return array<string, mixed> */
    private function details(User $actor, string $channel, array $data): array
    {
        $delivery = $channel === 'delivery';
        $valid = Validator::make($data, [
            'customer_name' => ['required', 'string', 'max:120'],
            'contact' => [$delivery ? 'required' : 'nullable', 'string', 'max:60'],
            'address' => [$delivery ? 'required' : 'nullable', 'string', 'max:300'],
            'delivery_zone_id' => [$delivery ? 'required' : 'prohibited', 'nullable', 'integer'],
            'instructions' => ['nullable', 'string', 'max:300'],
            'expected_at' => ['nullable', 'date_format:H:i'],
            'courier' => ['nullable', 'string', 'max:120'],
        ], [], ['customer_name' => 'nome', 'contact' => 'contacto', 'address' => 'endereço', 'delivery_zone_id' => 'zona', 'expected_at' => 'previsão'])->validate();
        if ($delivery) {
            $zone = DeliveryZone::where('establishment_id', $actor->establishment_id)->findOrFail($valid['delivery_zone_id']);
            abort_unless($zone->active, 409, 'A zona '.$zone->name.' está inativa.');
        }
        $valid['expected_at'] = isset($valid['expected_at'])
            ? CarbonImmutable::createFromFormat('H:i', $valid['expected_at'], 'Africa/Maputo')->utc() : null;
        if (! $delivery) {
            $valid['address'] = null;
            $valid['delivery_zone_id'] = null;
        }

        return $valid;
    }

    /** Delivery fee as its own line, priced from the zone now, without product or stock. */
    private function fee(User $actor, ServiceAccount $account): ?ServiceItem
    {
        $zone = DeliveryZone::findOrFail($account->delivery_zone_id);
        if ($zone->fee_cents === 0) {
            return null;
        }

        return ServiceItem::create(['establishment_id' => $actor->establishment_id, 'service_account_id' => $account->id, 'kind' => 'delivery_fee',
            'product_id' => null, 'name' => 'Taxa de entrega · '.$zone->name, 'unit' => 'un', 'quantity' => '1',
            'unit_price' => Money::input($zone->fee_cents), 'price_version' => $zone->version, 'product_version' => 0,
            'total_cents' => $zone->fee_cents, 'added_by' => $actor->id, 'created_at' => now()]);
    }

    /** Order that is paid in full, has nothing left to charge and nothing left in preparation. */
    private function ready(User $actor, array $data, string $channel): ServiceAccount
    {
        $account = $this->tables->account($actor, $data);
        abort_unless($account->channel === $channel, 409, $channel === 'takeaway' ? 'Só pedidos takeaway são levantados.' : 'Só pedidos de entrega são expedidos.');
        abort_if($account->items->contains(fn (ServiceItem $item) => $item->remaining()->isPositive()), 409, 'Ainda há itens por cobrar ou cancelar.');
        abort_unless($account->items->contains(fn (ServiceItem $item) => BigDecimal::of($item->sold_quantity)->isPositive()), 409, 'O pedido não tem itens cobrados. Para desistir, cancele o pedido.');
        abort_unless($this->tables->settled($account), 409, 'O pedido tem de estar pago antes de sair. A cobrança na entrega ainda não está disponível.');
        abort_if($account->kitchenTickets()->whereIn('state', ['pending', 'preparing'])->get()->contains(fn (KitchenTicket $ticket) => $ticket->lines->contains(
            fn ($line) => $line->attached()->isPositive())), 409, 'Ainda há itens em preparação na cozinha.');

        return $account;
    }

    private function dispatched(User $actor, array $data): ServiceAccount
    {
        $account = ServiceAccount::where('establishment_id', $actor->establishment_id)->findOrFail($data['account_id'] ?? 0);
        ExecuteCommand::version($account, $data);
        abort_unless($account->channel === 'delivery' && $account->state === 'open' && $account->fulfilment === 'dispatched', 409, 'Este pedido não está em entrega.');

        return $account;
    }

    /** Ready kitchen tickets leave with the customer or the courier; finished stock products leave stock now. */
    private function handOver(User $actor, int $command, ServiceAccount $account, array $data): void
    {
        $this->consumption->handOver($actor, $command, $account, $data);
        foreach ($account->kitchenTickets()->where('state', 'ready')->get() as $ticket) {
            $ticket->update(['state' => 'delivered', 'delivered_by' => $actor->id, 'delivered_at' => now(), 'version' => $ticket->version + 1]);
        }
    }
}
