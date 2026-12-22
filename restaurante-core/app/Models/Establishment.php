<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Establishment extends Model
{
    protected $table = 'establishments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['stock_started_at' => 'datetime', 'live_at' => 'datetime'];
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function halls()
    {
        return $this->hasMany(Hall::class);
    }
}
