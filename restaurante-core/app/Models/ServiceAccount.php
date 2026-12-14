<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Table service (atendimento): groups tables, consumed items and the sales created from them. */
class ServiceAccount extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['version' => 'integer', 'guests' => 'integer', 'opened_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ServiceItem::class)->orderBy('id');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class)->orderBy('id');
    }

    /** Tables currently assigned (not released). */
    public function tables(): BelongsToMany
    {
        return $this->belongsToMany(RestaurantTable::class, 'service_account_tables')->wherePivotNull('released_at')->orderBy('code');
    }

    public function label(): string
    {
        $names = $this->tables->pluck('name')->implode(' + ');

        return $names !== '' ? $names : 'Atendimento #'.$this->id;
    }
}
