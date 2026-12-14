<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PosOrderLine extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:6', 'unit_price' => 'decimal:6', 'total_cents' => 'integer'];
    }
}
