<?php // app/Models/Stocktake.php

namespace App\Models;

use App\Models\Traits\ShopScoped;
use App\Models\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Stocktake extends Model
{
    use TenantScoped, ShopScoped;

    protected $fillable = [
        'tenant_id',
		'shop_id',
        'warehouse_id',
        'user_id',
        'status',
        'remark',
    ];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(StocktakeItem::class);
    }
}