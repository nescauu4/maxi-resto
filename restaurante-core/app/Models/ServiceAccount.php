<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table service (atendimento): groups tables, consumed items and the sales created from them. */
class ServiceAccount extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['version' => 'integer', 'guests' => 'integer', 'opened_at' => 'datetime', 'closed_at' => 'datetime',
            'expected_at' => 'datetime', 'dispatched_at' => 'datetime', 'fulfilled_at' => 'datetime', 'bill_requested_at' => 'datetime'];
    }

    public const STAGES = ['received' => 'Recebido', 'preparing' => 'Em preparação', 'ready' => 'Pronto', 'picked_up' => 'Levantado',
        'dispatched' => 'Expedido', 'delivered' => 'Entregue', 'failed' => 'Falhou', 'cancelled' => 'Cancelado'];

    public function zone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'delivery_zone_id');
    }

    /** Pickup/delivery reference shown to the customer and on the KDS (T-12, E-13). */
    public function reference(): string
    {
        return ['takeaway' => 'T-', 'delivery' => 'E-'][$this->channel] ?? '#';
    }

    /**
     * Takeaway/delivery state (POS-07): explicit after pickup, dispatch or closing; before that, derived
     * from the kitchen tickets of the order.
     */
    public function stage(): string
    {
        if ($this->fulfilment) {
            return $this->fulfilment;
        }
        $states = $this->kitchenTickets()->where('state', '<>', 'cancelled')->pluck('state');
        if ($states->contains('preparing') || ($states->contains('pending') && $states->intersect(['ready', 'delivered'])->isNotEmpty())) {
            return 'preparing';
        }

        return $states->isNotEmpty() && ! $states->contains('pending') ? 'ready' : 'received';
    }

    public function items(): HasMany
    {
        return $this->hasMany(ServiceItem::class)->orderBy('id');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class)->orderBy('id');
    }

    /** Kitchen tickets with a line for one of this account's items (transferred and merged items included). */
    public function kitchenTickets(): Builder
    {
        return KitchenTicket::whereIn('id', KitchenTicketLine::whereIn('service_item_id', ServiceItem::where('service_account_id', $this->id)->select('id'))
            ->select('kitchen_ticket_id'))->orderBy('id');
    }

    /** True while a ticket not yet delivered still asks the kitchen for one of this account's items. */
    public function awaitsKitchen(): bool
    {
        return KitchenTicketLine::whereIn('service_item_id', ServiceItem::where('service_account_id', $this->id)->select('id'))
            ->whereRaw('quantity - cancelled_quantity - transferred_quantity > 0')
            ->whereHas('ticket', fn ($query) => $query->whereIn('state', KitchenTicket::OPEN_STATES))->exists();
    }

    /** Tables currently assigned (not released). */
    public function tables(): BelongsToMany
    {
        return $this->belongsToMany(RestaurantTable::class, 'service_account_tables')->wherePivotNull('released_at')->orderBy('code');
    }

    public function billRequester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'bill_requested_by');
    }

    /** The bill was asked for and nothing was sold since: the cash desk still has to answer it (MVL-A). */
    public function billPending(): bool
    {
        if ($this->state !== 'open' || $this->bill_requested_at === null) {
            return false;
        }
        $lastSale = $this->relationLoaded('sales') ? $this->sales->max('confirmed_at') : $this->sales()->max('confirmed_at');

        return $lastSale === null || $this->bill_requested_at->gt($lastSale);
    }

    public function label(): string
    {
        if ($this->channel === 'takeaway' || $this->channel === 'delivery') {
            return ($this->channel === 'takeaway' ? 'Takeaway ' : 'Entrega ').$this->reference().$this->id.' · '.$this->customer_name;
        }
        $names = $this->tables->pluck('name')->implode(' + ');

        return $names !== '' ? $names : 'Atendimento #'.$this->id;
    }
}
