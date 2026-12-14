<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cash carried from one register session to another (POS-05). */
class CashTransfer extends Model
{
    public const STATES = ['pending' => 'Por aceitar', 'accepted' => 'Aceite', 'rejected' => 'Recusada · dinheiro devolvido'];

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'version' => 'integer', 'requested_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'source_session_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'target_session_id');
    }
}
