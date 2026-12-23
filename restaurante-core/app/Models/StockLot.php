<?php

namespace App\Models;

use App\Support\LocalDate;
use Carbon\CarbonImmutable;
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
        return LocalDate::past($this->expires_at);
    }

    /** Whole days from the restaurant's today until the expiry date: 0 on the last usable day, negative once expired. */
    public function daysToExpiry(): ?int
    {
        return $this->expires_at === null ? null : (int) CarbonImmutable::parse(LocalDate::today())->diffInDays($this->expires_at->toDateString(), false);
    }

    public function label(): string
    {
        return ($this->lot_code ?: 'Lote '.$this->id).($this->expires_at ? ' · val. '.$this->expires_at->format('d/m/Y') : '');
    }
}
