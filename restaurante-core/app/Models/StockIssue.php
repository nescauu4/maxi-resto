<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stock exit per source and product (RN-10): ingredients of a kitchen parcel, a counter line or a production
 * parcel, or the finished product handed to the customer. Reversals for intact goods reduce it, never delete it.
 */
class StockIssue extends Model
{
    public const SOURCES = ['kitchen_line' => 'Pedido de cozinha', 'service_item' => 'Atendimento', 'pos_order_line' => 'Venda de balcão', 'production_batch' => 'Produção'];

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['cost_cents' => 'integer', 'provisional' => 'boolean', 'created_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function recipeVersion(): BelongsTo
    {
        return $this->belongsTo(RecipeVersion::class);
    }
}
