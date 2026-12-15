<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Kitchen ticket (KDS): one «Enviar para a cozinha», prepared as a whole: pending → preparing → ready → delivered. */
class KitchenTicket extends Model
{
    public const STATES = ['pending' => 'Por preparar', 'preparing' => 'Em preparação', 'ready' => 'Pronto', 'delivered' => 'Entregue', 'cancelled' => 'Cancelado'];

    public const OPEN_STATES = ['pending', 'preparing', 'ready'];

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['number' => 'integer', 'version' => 'integer', 'sent_at' => 'datetime', 'started_at' => 'datetime', 'ready_at' => 'datetime',
            'delivered_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(KitchenTicketLine::class)->orderBy('id');
    }

    public function latestPrint(): HasOne
    {
        // The type filter must be inside the «latest» subquery: a receipt of a sale with the same id is another document.
        return $this->hasOne(PrintJob::class, 'document_id')->where('document_type', 'kitchen_ticket')->ofMany(['copy_number' => 'max'], fn ($query) => $query->where('document_type', 'kitchen_ticket'));
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(ServiceAccount::class, 'service_account_id');
    }

    public function stateLabel(): string
    {
        return self::STATES[$this->state];
    }

    /** True when every line was cancelled: nothing is left to prepare or deliver. Transferred portions live on in their own lines. */
    public function fullyCancelled(): bool
    {
        return $this->lines->every(fn (KitchenTicketLine $line) => ! $line->attached()->isPositive());
    }
}
