<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sale extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['total_cents' => 'integer', 'paid_cents' => 'integer', 'discount_cents' => 'integer', 'adjusted_cents' => 'integer', 'refunded_cents' => 'integer', 'version' => 'integer', 'confirmed_at' => 'datetime', 'credit_due_at' => 'date'];
    }

    public function lines()
    {
        return $this->hasMany(SaleLine::class);
    }

    public function payments()
    {
        return $this->hasMany(PaymentAttempt::class);
    }

    public function balance(): int
    {
        return max(0, $this->netTotal() - $this->netPaid());
    }

    public function netTotal(): int
    {
        return $this->total_cents - ($this->adjusted_cents ?? 0);
    }

    public function netPaid(): int
    {
        return $this->paid_cents - ($this->refunded_cents ?? 0);
    }

    public function credit(): int
    {
        return max(0, $this->netPaid() - $this->netTotal());
    }

    public function serviceAccount()
    {
        return $this->belongsTo(ServiceAccount::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function b2bOrder()
    {
        return $this->belongsTo(B2bOrder::class);
    }

    public function refunds()
    {
        return $this->hasMany(PaymentRefund::class);
    }
}
