<?php // app/Models/StocktakeItem.php

namespace App\Models;

use App\Models\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StocktakeItem extends Model
{
    use TenantScoped;
	
	protected $fillable = [
        'tenant_id','stocktake_id', 'product_id', 'system_quantity', 
        'actual_quantity', 'cost_price'
    ];

    // 強制數值嚴謹性
    protected $casts = [
        'system_quantity' => 'decimal:4',
        'actual_quantity' => 'decimal:4',
        'cost_price'      => 'decimal:4',
    ];
	
	public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}