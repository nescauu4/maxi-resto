<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Hall extends Model
{
    protected $table = 'halls';

    protected $guarded = ['id'];

    public function tables()
    {
        return $this->hasMany(RestaurantTable::class);
    }

    public function establishment()
    {
        return $this->belongsTo(Establishment::class);
    }
}
