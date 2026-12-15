<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class B2bOrderLine extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    public function order(): BelongsTo
    {
        return $this->belongsTo(B2bOrder::class, 'b2b_order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function productionOrders(): HasMany
    {
        return $this->hasMany(ProductionOrder::class)->orderBy('id');
    }

    /** Quantity still to deliver. */
    public function remaining(): BigDecimal
    {
        return BigDecimal::of($this->quantity)->minus($this->delivered_quantity)->minus($this->cancelled_quantity);
    }

    /**
     * Quantity already covered by production for this line: planned for open orders, made for closed ones.
     * Generating production again only plans what is still missing (ERP-08).
     */
    public function planned(): BigDecimal
    {
        return $this->productionOrders->reduce(function (BigDecimal $sum, ProductionOrder $order) {
            return $sum->plus(in_array($order->state, ['planned', 'in_progress'], true)
                ? $order->planned_quantity
                : (string) $order->batches()->sum('good_quantity'));
        }, BigDecimal::zero());
    }
}
