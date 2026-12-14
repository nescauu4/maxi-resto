<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RestaurantTable extends Model
{
    protected $table = 'restaurant_tables';

    protected $guarded = ['id'];

    public function hall()
    {
        return $this->belongsTo(Hall::class);
    }
}
