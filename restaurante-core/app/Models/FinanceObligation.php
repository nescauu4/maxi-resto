<?php

namespace App\Models;

use App\Support\LocalDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something the restaurant owes (ERP-09): an expense approved by the manager or the invoice of a received purchase.
 * Approving does not pay; payments reduce the balance and keep their own state (RN-18).
 */
class FinanceObligation extends Model
{
    public const KINDS = ['expense' => 'Despesa', 'supplier' => 'Fornecedor'];

    public const STATES = ['requested' => 'Por aprovar', 'approved' => 'Aprovada · por pagar', 'paid' => 'Paga', 'rejected' => 'Rejeitada', 'cancelled' => 'Cancelada'];

    /** Proposed categories for the pilot; a supplier obligation uses «purchases». */
    public const CATEGORIES = [
        'rent' => 'Renda', 'utilities' => 'Água, energia e comunicações', 'staff' => 'Pessoal', 'maintenance' => 'Manutenção e reparações',
        'supplies' => 'Consumíveis e limpeza', 'transport' => 'Transporte e combustível', 'fees' => 'Taxas e licenças', 'services' => 'Serviços externos',
        'purchases' => 'Compras de mercadoria', 'other' => 'Outras',
    ];

    public const PAYMENT_METHODS = ['cash' => 'Dinheiro (caixa)', 'transfer' => 'Transferência bancária', 'mpesa' => 'M-Pesa', 'emola' => 'e-Mola', 'card' => 'Cartão', 'cheque' => 'Cheque'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'paid_cents' => 'integer', 'version' => 'integer', 'due_at' => 'date', 'decided_at' => 'datetime'];
    }

    public function reference(): string
    {
        return ($this->kind === 'supplier' ? 'CP-' : 'DSP-').$this->id;
    }

    public function balance(): int
    {
        return $this->amount_cents - $this->paid_cents;
    }

    public function payable(): bool
    {
        return $this->state === 'approved' && $this->balance() > 0;
    }

    public function overdue(): bool
    {
        return $this->payable() && LocalDate::past($this->due_at);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ObligationPayment::class, 'obligation_id')->orderBy('id');
    }
}
