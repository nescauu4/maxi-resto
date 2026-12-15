<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Production for stock (ST-05): planned → in progress → completed, or cancelled; consumption happens per parcel. */
class ProductionOrder extends Model
{
    public const STATES = ['planned' => 'Planeada', 'in_progress' => 'Em curso', 'completed' => 'Concluída', 'cancelled' => 'Cancelada'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'closed_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(RecipeVersion::class, 'recipe_version_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'location_id');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(ProductionBatch::class)->orderBy('sequence');
    }

    public function reference(): string
    {
        return 'OP-'.$this->id;
    }

    /** Planned quantity not yet confirmed in a parcel. */
    public function unconfirmed(): BigDecimal
    {
        return BigDecimal::of($this->planned_quantity)->minus((string) $this->batches()->sum('quantity'));
    }
}
