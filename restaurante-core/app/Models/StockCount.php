<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Physical count (ERP-05). Its location (or product within it) is frozen while counting or submitted. */
class StockCount extends Model
{
    public const STATES = ['counting' => 'Em contagem', 'submitted' => 'Por aprovar', 'approved' => 'Aprovada', 'cancelled' => 'Cancelada'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'recounts' => 'integer', 'cutoff_at' => 'datetime', 'submitted_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'location_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockCountLine::class)->orderBy('product_id')->orderBy('lot_id');
    }
}
