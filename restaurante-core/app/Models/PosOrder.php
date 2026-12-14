<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PosOrder extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'discount_cents' => 'integer'];
    }

    public function lines()
    {
        return $this->hasMany(PosOrderLine::class);
    }

    public function sale()
    {
        return $this->hasOne(Sale::class);
    }
}
