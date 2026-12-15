<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Partial delivery: its sale is confirmed first; goods leave only when the sale is settled or on approved credit (PR-05). */
class B2bDelivery extends Model
{
    public const STATES = ['awaiting_payment' => 'A aguardar pagamento', 'dispatched' => 'Entregue'];

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'dispatched_at' => 'datetime'];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(B2bOrder::class, 'b2b_order_id');
    }
}
