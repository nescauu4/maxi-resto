<?php

namespace App\Models;

use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** B2B order created once from an accepted quotation. Payment status is separate; cancelling reduces only the remainder. */
class B2bOrder extends Model
{
    public const STATES = ['confirmed' => 'Confirmada', 'in_progress' => 'Em execução', 'partially_delivered' => 'Parcialmente entregue', 'completed' => 'Concluída', 'cancelled' => 'Cancelada'];

    public const OPEN_STATES = ['confirmed', 'in_progress', 'partially_delivered'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expected_at' => 'date', 'total_cents' => 'integer', 'version' => 'integer', 'closed_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(B2bOrderLine::class)->orderBy('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(CustomerReceipt::class)->orderBy('id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(B2bDelivery::class)->orderBy('id');
    }

    public function reference(): string
    {
        return 'ENC-'.$this->id;
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN_STATES, true);
    }

    /** Value of quantities neither delivered nor cancelled, at the agreed prices. */
    public function remainingCents(): int
    {
        return (int) $this->lines->sum(fn (B2bOrderLine $line) => $line->remaining()->isPositive() ? Money::line((string) $line->remaining(), $line->unit_price) : 0);
    }

    /** Confirmed deposit of this order not yet allocated to a sale. */
    public function availableDeposit(): int
    {
        return (int) $this->receipts->where('state', 'confirmed')->sum(fn (CustomerReceipt $receipt) => $receipt->available());
    }

    public function delivered(): bool
    {
        return $this->lines->every(fn (B2bOrderLine $line) => ! $line->remaining()->isPositive())
            && $this->lines->contains(fn (B2bOrderLine $line) => BigDecimal::of($line->delivered_quantity)->isPositive());
    }
}
