<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Portion of a service item sent in a kitchen ticket. Cancelled and transferred portions stay visible (RN-09). */
class KitchenTicketLine extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:6', 'cancelled_quantity' => 'decimal:6', 'transferred_quantity' => 'decimal:6'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(KitchenTicket::class, 'kitchen_ticket_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ServiceItem::class, 'service_item_id');
    }

    /** Line whose ingredient consumption this line carries: itself, or the line it was transferred from. */
    public function consumptionLineId(): int
    {
        return StockIssue::where('source_type', 'kitchen_line')->where('source_id', $this->id)->exists() || ! $this->origin_line_id ? $this->id : $this->origin_line_id;
    }

    /**
     * Quantity this line still asks the kitchen for. A transferred portion is not lost: it continues
     * in a new line of the same ticket, attached to the destination item.
     */
    public function attached(): BigDecimal
    {
        return BigDecimal::of($this->quantity)->minus($this->cancelled_quantity)->minus($this->transferred_quantity);
    }
}
