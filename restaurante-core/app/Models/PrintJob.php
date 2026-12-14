<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One copy of a receipt or kitchen ticket and what happened to it (RN-22, TS-53). */
class PrintJob extends Model
{
    public const STATES = ['pending' => 'Por confirmar', 'printed' => 'Impresso', 'failed' => 'Não saiu', 'uncertain' => 'Resultado incerto'];

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['copy_number' => 'integer', 'version' => 'integer', 'requested_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function label(): string
    {
        return $this->copy_kind === 'original' ? 'Original' : 'Reimpressão n.º '.($this->copy_number - 1);
    }
}
