<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ingredient of a recipe version, in the ingredient's base unit, gross or net with an explicit loss rate. */
class RecipeComponent extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Gross quantity for the recipe yield: net / (1 − loss) when given net, otherwise as written (ERP-06). */
    public function gross(): BigDecimal
    {
        return $this->basis === 'net'
            ? BigDecimal::of($this->quantity)->dividedBy(BigDecimal::one()->minus($this->loss_rate), 12, RoundingMode::HalfUp)
            : BigDecimal::of($this->quantity);
    }
}
