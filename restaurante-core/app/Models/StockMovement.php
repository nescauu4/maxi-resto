<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Signed ledger entry. Never edited; corrections are new movements. */
class StockMovement extends Model
{
    public const KINDS = ['receipt' => 'Receção de compra', 'opening' => 'Inventário de abertura', 'found' => 'Entrada sem compra', 'transfer_out' => 'Transferência · saída', 'transfer_in' => 'Transferência · entrada', 'adjustment' => 'Ajuste aprovado', 'waste' => 'Desperdício aprovado', 'count_adjustment' => 'Ajuste de contagem', 'shortage' => 'Falta autorizada', 'shortage_regularization' => 'Regularização de falta', 'consumption' => 'Consumo de ingredientes', 'dispatch' => 'Saída para o cliente', 'reversal' => 'Reposição de intacto', 'production_output' => 'Entrada de produção'];

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'location_id');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(StockLot::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
