<?php

namespace App\Models;

use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Item consumed in a table service; quantities are resolved by sale, cancellation or transfer. */
class ServiceItem extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:6', 'unit_price' => 'decimal:6', 'sold_quantity' => 'decimal:6', 'cancelled_quantity' => 'decimal:6',
            'transferred_quantity' => 'decimal:6', 'sent_quantity' => 'decimal:6', 'total_cents' => 'integer', 'created_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Quantity not yet sold, cancelled or transferred. */
    public function remaining(): BigDecimal
    {
        return BigDecimal::of($this->quantity)->minus($this->sold_quantity)->minus($this->cancelled_quantity)->minus($this->transferred_quantity);
    }

    /** Quantity still in the service account that was not sent to the kitchen yet. */
    public function unsent(): BigDecimal
    {
        if ($this->kind === 'delivery_fee') {
            return BigDecimal::zero();
        }

        return BigDecimal::of($this->quantity)->minus($this->cancelled_quantity)->minus($this->transferred_quantity)->minus($this->sent_quantity);
    }

    /** Value of the unresolved quantity, using the same cumulative rounding as a sale of it. */
    public function remainingCents(): int
    {
        $sold = BigDecimal::of($this->sold_quantity);

        return Money::line((string) $sold->plus($this->remaining()), $this->unit_price) - Money::line((string) $sold, $this->unit_price);
    }
}
