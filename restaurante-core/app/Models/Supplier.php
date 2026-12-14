<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Supplier used by purchases (ERP-02). Deactivation keeps history. */
class Supplier extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'version' => 'integer'];
    }
}
