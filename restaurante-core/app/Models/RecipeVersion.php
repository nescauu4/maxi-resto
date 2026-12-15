<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Recipe version (ST-03, RN-14): a draft is editable; once active it is fixed and a change is a new version. */
class RecipeVersion extends Model
{
    public const STATES = ['draft' => 'Rascunho', 'active' => 'Em vigor', 'retired' => 'Substituída'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'version' => 'integer', 'activated_at' => 'datetime', 'retired_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function activatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function components(): HasMany
    {
        return $this->hasMany(RecipeComponent::class)->orderBy('id');
    }
}
