<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One customer phone at one table (MVL-02): created by reading the table QR, linked to the table service when staff
 * approves its first order. It only ever reads and writes its own orders (PR-19, RN-20).
 */
class QrSession extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected $hidden = ['token_hash'];

    public const CLOSED_REASONS = ['account_closed' => 'O atendimento da mesa foi encerrado.', 'table_released' => 'A mesa foi libertada.',
        'expired' => 'A sessão expirou.', 'qr_renewed' => 'O código QR da mesa foi renovado.'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'last_seen_at' => 'datetime', 'expires_at' => 'datetime', 'linked_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class, 'restaurant_table_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(ServiceAccount::class, 'service_account_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(QrOrder::class)->orderByDesc('id');
    }
}
