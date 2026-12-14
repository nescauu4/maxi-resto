<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CashSession extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['version' => 'integer', 'opening_cents' => 'integer', 'counted_cents' => 'integer', 'expected_cents' => 'integer', 'difference_cents' => 'integer', 'closing_snapshot' => 'array', 'opened_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function movements()
    {
        return $this->hasMany(CashMovement::class);
    }

    public function device()
    {
        return $this->belongsTo(Device::class);
    }

    public function operator()
    {
        return $this->belongsTo(User::class, 'operator_id');
    }
}
