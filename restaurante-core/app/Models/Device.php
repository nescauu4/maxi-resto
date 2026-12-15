<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Device extends Model
{
    protected $table = 'devices';

    protected $guarded = ['id'];

    protected $hidden = ['credential_hash'];

    /** POS/KDS: the printer its copies go to (DEV-A); none prints through the browser. */
    public function printer(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'printer_id');
    }

    /** PRINT devices: connection and paper settings. */
    public function printerSetting(): HasOne
    {
        return $this->hasOne(PrinterSetting::class);
    }
}
