<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Balance projection per product, location and lot; reconcilable with the movement ledger. A null lot is the shortage exception balance. */
class StockBalance extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['version' => 'integer', 'updated_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'location_id');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(StockLot::class);
    }
}
