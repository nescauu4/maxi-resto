<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** External evidence (statement line) of a receiving account, linked to the receipt it proves, if any (ERP-09). */
class ReconciliationLine extends Model
{
    public const STATUSES = ['matched' => 'Corresponde', 'divergent' => 'Valor divergente', 'unmatched' => 'Recebido sem registo', 'resolved' => 'Resolvida'];

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'expected_cents' => 'integer', 'observed_on' => 'date', 'created_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(ReceivingAccount::class, 'receiving_account_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
