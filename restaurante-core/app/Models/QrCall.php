<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Customer call from the table QR: open → accepted (one responsible) → done; cancelled by the customer before (MVL-04). */
class QrCall extends Model
{
    protected $guarded = ['id', 'active_key'];

    public $timestamps = false;

    public const ACTIVE = ['open', 'accepted'];

    public const KINDS = ['waiter' => 'Chamar o garçom', 'bill' => 'Pedir a conta'];

    public const STATES = ['open' => 'Aguarda um garçom', 'accepted' => 'Um garçom vem a caminho', 'done' => 'Atendida',
        'cancelled' => 'Cancelada', 'expired' => 'Terminou com a sessão'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'created_at' => 'datetime', 'accepted_at' => 'datetime', 'done_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(QrSession::class, 'qr_session_id');
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class, 'restaurant_table_id');
    }

    public function acceptor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    public function finisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    /** Short label for staff lists: «Garçom» or «Conta». */
    public function kindLabel(): string
    {
        return $this->kind === 'bill' ? 'Pedido de conta' : 'Chamada do garçom';
    }
}
