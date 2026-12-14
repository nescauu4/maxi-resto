<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table service (atendimento): groups tables, consumed items and the sales created from them. */
class ServiceAccount extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['version' => 'integer', 'guests' => 'integer', 'opened_at' => 'datetime', 'closed_at' => 'datetime'];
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

    public function label(): string
    {
        $names = $this->tables->pluck('name')->implode(' + ');

        return $names !== '' ? $names : 'Atendimento #'.$this->id;
    }
}
