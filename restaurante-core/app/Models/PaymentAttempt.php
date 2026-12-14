<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentAttempt extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'refunded_cents' => 'integer', 'tendered_cents' => 'integer', 'change_cents' => 'integer', 'created_at' => 'datetime', 'verified_at' => 'datetime'];
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function account()
    {
        return $this->belongsTo(ReceivingAccount::class, 'receiving_account_id');
    }

    public function scopeUnresolved($query)
    {
        return $query->where(fn ($q) => $q->where('state', 'pending')->orWhere(fn ($q) => $q->where('state', 'divergent')->whereColumn('refunded_cents', '<', 'amount_cents')));
    }
}
