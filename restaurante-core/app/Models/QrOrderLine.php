<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Line of a QR order with the price the customer accepted; previous_unit_price keeps the one before a change (RN-21). */
class QrOrderLine extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:6', 'unit_price' => 'decimal:6', 'previous_unit_price' => 'decimal:6', 'total_cents' => 'integer',
            'price_version' => 'integer', 'product_version' => 'integer'];
    }
}
