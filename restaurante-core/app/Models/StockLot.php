<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Origin of physical stock with its own unit cost (PR-08). Two receipts never share a record, even with the same supplier lot code. */
class StockLot extends Model
{
    public const ORIGINS = ['receipt' => 'Compra', 'opening' => 'Inventário de abertura', 'found' => 'Entrada sem compra', 'production' => 'Produção'];

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['expires_at' => 'date', 'received_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** Expired lots stay blocked for normal use (RN-12). */
    public function expired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->lt(today());
    }

    public function label(): string
    {
        return ($this->lot_code ?: 'Lote '.$this->id).($this->expires_at ? ' · val. '.$this->expires_at->format('d/m/Y') : '');
    }
}
