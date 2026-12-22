<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Last number used by one kind of document in one year. Rehearsal and real documents never share a series. */
class InvoiceSeries extends Model
{
    protected $table = 'invoice_series';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['live' => 'boolean', 'last_number' => 'integer', 'last_issued_at' => 'datetime'];
    }
}
