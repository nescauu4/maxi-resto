<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One payment of an obligation. Cash goes through a cash session; a voided payment stays in the history. */
class ObligationPayment extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'paid_at' => 'date', 'created_at' => 'datetime', 'voided_at' => 'datetime'];
    }

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(FinanceObligation::class, 'obligation_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
