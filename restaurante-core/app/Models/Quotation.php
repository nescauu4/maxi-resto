<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Quotation version: draft → issued → accepted/rejected; a change after issue is a new revision (ERP-08, TS-45). */
class Quotation extends Model
{
    public const STATES = ['draft' => 'Rascunho', 'issued' => 'Emitida', 'accepted' => 'Aceite', 'rejected' => 'Rejeitada', 'superseded' => 'Substituída', 'expired' => 'Expirada'];

    public const TERMS = ['prepaid' => 'Pagamento antes da entrega', 'credit' => 'Crédito ao cliente'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['valid_until' => 'date', 'expected_at' => 'date', 'total_cents' => 'integer', 'revision' => 'integer', 'version' => 'integer',
            'issued_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(QuotationLine::class)->orderBy('id');
    }

    public function order(): HasOne
    {
        return $this->hasOne(B2bOrder::class);
    }

    public function reference(): string
    {
        return 'COT-'.$this->series.'/'.$this->revision;
    }

    /** An issued quotation past its validity is expired: it can no longer be accepted, only renewed as a new revision. */
    public function expired(): bool
    {
        return $this->state === 'issued' && $this->valid_until !== null && $this->valid_until->lt(today());
    }

    public function displayState(): string
    {
        return self::STATES[$this->expired() ? 'expired' : $this->state];
    }
}
