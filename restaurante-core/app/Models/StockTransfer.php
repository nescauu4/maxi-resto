<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Immediate transfer between two locations of the same establishment (CT-01). */
class StockTransfer extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
