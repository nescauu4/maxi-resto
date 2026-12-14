<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Stock location (ST-02): warehouse, kitchen, bar or cold room. */
class StockLocation extends Model
{
    public const KINDS = ['warehouse' => 'Armazém', 'kitchen' => 'Cozinha', 'bar' => 'Bar', 'cold_room' => 'Câmara'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'version' => 'integer'];
    }
}
