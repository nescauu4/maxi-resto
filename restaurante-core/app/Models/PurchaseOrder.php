<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Purchase order (ERP-03): draft → submitted → approved → received, or cancelled before receipt. */
class PurchaseOrder extends Model
{
    public const STATES = ['draft' => 'Rascunho', 'submitted' => 'Por aprovar', 'approved' => 'Aprovada · por receber', 'received' => 'Recebida', 'cancelled' => 'Cancelada'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'version' => 'integer', 'total_cents' => 'integer', 'approved_revision' => 'integer', 'approved_snapshot' => 'array', 'expected_at' => 'date', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'received_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'location_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class)->where('current', true)->orderBy('id');
    }

    /** Lines of every revision, for the history of earlier delivery checks. */
    public function allLines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class)->orderBy('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class)->orderByDesc('id');
    }

    public function reference(): string
    {
        return 'C-'.$this->id;
    }

    /** An approved purchase whose last delivery check did not match the approved quantities. */
    public function divergent(): bool
    {
        return $this->state === 'approved' && $this->receipts()->where('revision', $this->revision)->where('state', 'divergent')->exists();
    }
}
