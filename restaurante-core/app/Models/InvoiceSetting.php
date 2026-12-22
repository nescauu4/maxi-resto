<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Fiscal data of the restaurant, filled in by the administrator (DEC-026). Nothing here has an invented value. */
class InvoiceSetting extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['charges_vat' => 'boolean', 'enabled' => 'boolean', 'enabled_at' => 'datetime', 'version' => 'integer'];
    }

    public function defaultRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class, 'default_tax_rate_id');
    }
}
