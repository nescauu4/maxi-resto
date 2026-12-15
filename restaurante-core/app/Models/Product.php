<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $table = 'products';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'pos_enabled' => 'boolean', 'stock_tracked' => 'boolean', 'lot_tracked' => 'boolean', 'expiry_required' => 'boolean', 'version' => 'integer'];
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function stockLocation()
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id');
    }

    public function activeRecipe()
    {
        return $this->hasOne(RecipeVersion::class)->where('state', 'active');
    }

    public function prices()
    {
        return $this->hasMany(ProductPrice::class);
    }
}
