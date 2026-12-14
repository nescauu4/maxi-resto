<?php

namespace App\Actions\Pos;

use App\Models\KitchenTicket;
use App\Models\User;
use App\Support\PosTerminal;

/**
 * KDS transitions (POS-G). «Confirmar preparação» and «Pronto» are kitchen actions on a KDS device;
 * «Entregue» is confirmed by the POS that serves the table. The KDS never touches sales or payments.
 * Ingredient consumption is not posted yet: stock and recipes arrive with ERP-B/C.
 */
final class Kitchen
{
    public function __construct(private ExecuteCommand $commands) {}

    public function start(User $actor, PosTerminal $display, array $data): array
    {
        return $this->transition($actor, $display, 'kitchen.prepare', 'kds.ticket.started', $data, 'pending', 'preparing', 'started');
    }

    public function ready(User $actor, PosTerminal $display, array $data): array
    {
        return $this->transition($actor, $display, 'kitchen.prepare', 'kds.ticket.ready', $data, 'preparing', 'ready', 'ready');
    }

    public function deliver(User $actor, PosTerminal $terminal, array $data): array
    {
        return $this->transition($actor, $terminal, 'orders.create', 'pos.kitchen.delivered', $data, 'ready', 'delivered', 'delivered');
    }

    private function transition(User $actor, PosTerminal $terminal, string $permission, string $name, array $data, string $from, string $to, string $step): array
    {
        return $this->commands->run($actor, $terminal, $permission, $name, $data, function () use ($actor, $terminal, $data, $from, $to, $step) {
            $ticket = KitchenTicket::where('establishment_id', $actor->establishment_id)->findOrFail($data['ticket_id'] ?? 0);
            // Two cooks pressing the same button: the second one sees a stale version and changes nothing.
            ExecuteCommand::version($ticket, $data);
            abort_if($ticket->state === 'cancelled', 409, 'Este pedido foi cancelado.');
            abort_unless($ticket->state === $from, 409, 'Este pedido já está «'.$ticket->stateLabel().'».');
            $before = ['state' => $ticket->state, 'version' => $ticket->version];
            $ticket->fill(['state' => $to, $step.'_by' => $actor->id, $step.'_at' => now(), 'version' => $ticket->version + 1]);
            if ($terminal->kind === 'KDS') {
                $ticket->{$step.'_device_id'} = $terminal->id;
            }
            $ticket->save();

            return ['type' => 'kitchen_ticket', 'id' => $ticket->id, 'number' => $ticket->number, 'state' => $to, 'version' => $ticket->version,
                'before' => $before, 'stock_posted' => false];
        });
    }
}
