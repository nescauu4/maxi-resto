<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Identified customer (ERP-08). Credit stays off until a manager sets limit and term (PR-10, RN-17). */
class Customer extends Model
{
    public const KINDS = ['person' => 'Particular', 'company' => 'Empresa'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'credit_limit_cents' => 'integer', 'credit_days' => 'integer', 'credit_approved_at' => 'datetime', 'version' => 'integer'];
    }

    public function creditEnabled(): bool
    {
        return $this->credit_limit_cents !== null;
    }

    public function creditApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'credit_approved_by');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(B2bOrder::class)->orderByDesc('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(CustomerReceipt::class)->orderByDesc('id');
    }
}
