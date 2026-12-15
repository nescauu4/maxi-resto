<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Customer order sent from the table QR. Only an approved order reaches the table service and the kitchen (OP-02). */
class QrOrder extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    public const AWAITING = ['pending', 'review'];

    public const STATES = ['pending' => 'Aguarda aprovação', 'review' => 'Preço alterado: aguarda o cliente', 'approved' => 'Aprovado',
        'rejected' => 'Recusado', 'withdrawn' => 'Retirado pelo cliente', 'expired' => 'Sem resposta: a sessão terminou'];

    protected function casts(): array
    {
        return ['total_cents' => 'integer', 'version' => 'integer', 'submitted_at' => 'datetime', 'review_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(QrOrderLine::class)->orderBy('id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(QrSession::class, 'qr_session_id');
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class, 'restaurant_table_id');
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(KitchenTicket::class, 'kitchen_ticket_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Public reference; never enough on its own to read the order (TS-28). */
    public function reference(): string
    {
        return 'Q-'.$this->id;
    }

    /** What the customer sees: after approval the kitchen state, never «na cozinha» before it (OP-02). */
    public function customerState(): string
    {
        if ($this->state !== 'approved') {
            return self::STATES[$this->state];
        }

        return match ($this->ticket?->state) {
            'preparing' => 'Em preparação',
            'ready' => 'Pronto',
            'delivered' => 'Entregue',
            'cancelled' => 'Cancelado na cozinha',
            default => 'Aprovado · enviado para a cozinha',
        };
    }
}
