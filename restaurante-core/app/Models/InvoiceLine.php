<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class InvoiceLine extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('As linhas de um documento emitido não se alteram.');
        static::updating($refuse);
        static::deleting($refuse);
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:6', 'unit_price' => 'decimal:6', 'discount_cents' => 'integer', 'net_cents' => 'integer',
            'tax_cents' => 'integer', 'total_cents' => 'integer', 'rate_bp' => 'integer'];
    }
}
