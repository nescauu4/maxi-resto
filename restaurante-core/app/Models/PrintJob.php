<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One copy of a receipt or kitchen ticket and what happened to it (RN-22, TS-53). */
class PrintJob extends Model
{
    public const STATES = ['pending' => 'Por confirmar', 'queued' => 'Na fila da impressora', 'sending' => 'A enviar à impressora',
        'sent' => 'Enviado à impressora', 'printed' => 'Impresso', 'failed' => 'Não saiu', 'uncertain' => 'Resultado incerto'];

    /** States in which another copy must wait: the paper may still come out. */
    public const OPEN = ['pending', 'queued', 'sending', 'uncertain'];

    /** States after which the next copy is a reprint: the paper came out or the printer accepted it. */
    public const DONE = ['printed', 'sent'];

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['copy_number' => 'integer', 'version' => 'integer', 'attempts' => 'integer', 'requested_at' => 'datetime', 'resolved_at' => 'datetime',
            'available_at' => 'datetime', 'claimed_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'printer_id');
    }

    public function label(): string
    {
        return $this->copy_kind === 'original' ? 'Original' : 'Reimpressão n.º '.($this->copy_number - 1);
    }
}
