<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $table = 'categories';

    /** Where its products are prepared: decides the printer each part of an order comes out of (DEC-027). */
    public const STATIONS = ['kitchen' => 'Cozinha', 'snack_bar' => 'Snack bar'];

    protected $guarded = ['id'];

    public function products()
    {
        return $this->hasMany(Product::class);
    }
}
