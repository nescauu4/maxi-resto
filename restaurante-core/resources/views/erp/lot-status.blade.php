@if($lot)
@if($lot->expired())<span class="flag bad">Vencido · bloqueado</span>
@elseif($lot->expires_at && $lot->expires_at->lte(today()->addDays(\App\Http\Controllers\Erp\StockController::EXPIRY_WARNING_DAYS)))<span class="flag wait">Vence em {{ (int) today()->diffInDays($lot->expires_at) }} dia(s)</span>
@else<span class="flag good">Utilizável</span>@endif
@else<span class="flag bad">Falta autorizada</span>@endif
