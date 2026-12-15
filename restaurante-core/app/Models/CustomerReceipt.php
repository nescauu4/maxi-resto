<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money received from a customer before a sale exists (deposit/advance, RN-16): it is customer credit, not sales
 * revenue, until allocated to a delivery sale. Allocation moves value from available to allocated without new money.
 */
class CustomerReceipt extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'allocated_cents' => 'integer', 'refunded_cents' => 'integer', 'created_at' => 'datetime', 'verified_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(B2bOrder::class, 'b2b_order_id');
    }

    public function available(): int
    {
        return $this->state === 'confirmed' ? $this->amount_cents - $this->allocated_cents - (int) $this->refunded_cents : 0;
    }
}
