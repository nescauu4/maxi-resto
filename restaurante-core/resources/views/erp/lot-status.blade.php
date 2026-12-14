@if($lot)
@if($lot->expired())<span class="status-pill text-danger">Vencido · bloqueado</span>
@elseif($lot->expires_at && $lot->expires_at->lte(today()->addDays(\App\Http\Controllers\Erp\StockController::EXPIRY_WARNING_DAYS)))<span class="status-pill">Vence em {{ (int) today()->diffInDays($lot->expires_at) }} dia(s)</span>
@else<span class="status-pill status-active">Utilizável</span>@endif
@else<span class="status-pill text-danger">Falta autorizada</span>@endif
