<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Delivery zone with its fee (PR-14). The fee is copied to each order when chosen. */
class DeliveryZone extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['fee_cents' => 'integer', 'active' => 'boolean', 'version' => 'integer'];
    }
}
