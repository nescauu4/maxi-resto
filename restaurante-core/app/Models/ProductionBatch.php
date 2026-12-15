<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Production parcel: confirming consumes its ingredients once; completing records good and lost quantities. */
class ProductionBatch extends Model
{
    public const STATES = ['in_progress' => 'Em curso', 'completed' => 'Concluída'];

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['sequence' => 'integer', 'cost_cents' => 'integer', 'provisional' => 'boolean', 'confirmed_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class, 'production_order_id');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(StockLot::class, 'output_lot_id');
    }
}
