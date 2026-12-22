<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Issued invoice or credit note (DEC-026). It keeps its own copy of every printed value, so later changes to products,
 * customers or settings never alter it. It is never edited or deleted: a correction is a credit note.
 */
class Invoice extends Model
{
    public const KINDS = ['invoice' => 'Fatura', 'credit_note' => 'Nota de crédito'];

    protected $guarded = ['id'];

    public $timestamps = false;

    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('Um documento emitido não se altera nem se apaga: corrige-se com nota de crédito.');
        static::updating($refuse);
        static::deleting($refuse);
    }

    protected function casts(): array
    {
        return ['live' => 'boolean', 'net_cents' => 'integer', 'tax_cents' => 'integer', 'total_cents' => 'integer', 'paid_cents' => 'integer',
            'taxes' => 'array', 'payments' => 'array', 'due_on' => 'date', 'issued_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('position');
    }

    public function credits(): HasMany
    {
        return $this->hasMany(self::class, 'credited_invoice_id')->orderBy('id');
    }

    public function credited(): BelongsTo
    {
        return $this->belongsTo(self::class, 'credited_invoice_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }

    /** What the credit notes have not cancelled yet. */
    public function outstanding(): int
    {
        return $this->total_cents - (int) $this->credits->sum('total_cents');
    }

    /** Unpaid when it was issued; later payments are on the sale, not on the document. */
    public function unpaid(): int
    {
        return $this->kind === 'invoice' ? $this->total_cents - $this->paid_cents : 0;
    }

    public function priceNote(): string
    {
        return $this->tax_cents > 0 ? 'Preços em meticais (MZN), com IVA incluído' : 'Preços em meticais (MZN)';
    }

    /** @param array{method: string, reference?: ?string} $payment */
    public static function paymentLabel(array $payment): string
    {
        return $payment['method'] === 'deposit' ? 'Sinal já recebido' : __('pos.'.$payment['method']).(($payment['reference'] ?? null) ? ' · '.$payment['reference'] : '');
    }

    public function title(): string
    {
        return self::KINDS[$this->kind].' '.$this->reference;
    }
}
