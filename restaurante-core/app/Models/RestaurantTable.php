<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RestaurantTable extends Model
{
    protected $table = 'restaurant_tables';

    protected $guarded = ['id'];

    /** The QR token is printed from the ADM only; it never goes to lists, audit or JSON. */
    protected $hidden = ['qr_token', 'qr_token_hash'];

    protected function casts(): array
    {
        return ['qr_token' => 'encrypted', 'qr_issued_at' => 'datetime'];
    }

    public function hall()
    {
        return $this->belongsTo(Hall::class);
    }
}
