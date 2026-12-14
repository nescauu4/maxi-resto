<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductPrice extends Model
{
    protected $table = 'product_prices';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['unit_price' => 'decimal:6', 'valid_from' => 'datetime', 'valid_to' => 'datetime'];
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
