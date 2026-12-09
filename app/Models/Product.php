<?php

namespace App\Models;

use App\Models\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Product extends Model
{
    use TenantScoped;
	
    protected $fillable = [
        'tenant_id', 
        'name',
        'sku',
        'is_unique',
        'price',
        'cost',
        'min_stock',
        'unit',
        'category_code',
        'bb_code',
        'c_code',
        'remark',
        'is_active',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'cost' => 'decimal:4',
        'is_unique' => 'boolean',
        'is_active' => 'boolean',
    ];
	
    public function getFullDisplayNameAttribute()
    {
        return "[{$this->sku}] {$this->name}";
    }

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function sales()
    {
        return $this->hasManyThrough(Sale::class, SaleItem::class);
    }
	
    public function getFormattedCostAttribute(): string
    {
        return 'NT$ ' . number_format($this->cost, 2);
    }
	
    public function getTotalStockAttribute(): int
    {
        if ($this->relationLoaded('inventories')) {
            return (int) $this->inventories->sum('quantity');
        }
        return (int) $this->inventories()->sum('quantity'); 
    }
	
    public function getAverageCostAttribute(): string
    {
        $inventories = $this->relationLoaded('inventories') 
            ? $this->inventories->where('quantity', '>', 0)
            : $this->inventories()->where('quantity', '>', 0)->get();
        
        if ($inventories->isEmpty()) return '0.00';

        $totalValue = '0.00';
        $totalQty = '0';

        foreach ($inventories as $inv) {
            $itemValue = bcmul($inv->quantity, $inv->cost, 4);
            $totalValue = bcadd($totalValue, $itemValue, 4);
            $totalQty = bcadd($totalQty, $inv->quantity, 0);
        }

        return bcdiv($totalValue, $totalQty, 2);
    }

    public function inventories()
    {
        return $this->hasMany(Inventory::class);
    }

    /**
     * 👈 修正：使用純 ORM 與 Session，避免繞過 Scope 與 auth()
     */
    public static function totalInventoryValue(): string
    {
        // 這裡的 $this->inventories() 會自動套用 Inventory 的 TenantScoped
        // 所以完全不需要手動 join 與 where tenant_id
        return (string) self::query()
            ->join('inventories', 'products.id', '=', 'inventories.product_id')
            ->select(DB::raw('SUM(inventories.quantity * products.cost) as total_value'))
            ->value('total_value') ?? '0';
    }
	
    public function scopeInCurrentShop($query)
    {
        return $query->whereHas('inventories.warehouse', function ($q) {
            $q->where('shop_id', 1); 
        }); 
    }

    public function scopeWithStockDistributions($query)
    {
        return $query->with(['inventories.warehouse.shop']);
    }

    public function getIsLowStockAttribute(): bool
    {
        return $this->total_stock <= $this->min_stock;
    }
	
    public function updateWeightedAverageCost(string $inboundQuantity, string $inboundCostTWD)
    {
        $currentQuantity = (string) $this->inventories()
            ->where('created_at', '<', now())
            ->sum('quantity');
		
        $currentCost = (string) $this->cost;

        if (bccomp($currentQuantity, '0', 4) <= 0 || bccomp($currentCost, '0', 4) <= 0) {
            $this->update(['cost' => $inboundCostTWD]);
            return;
        }

        $currentTotalValue = bcmul($currentQuantity, $currentCost, 4);
        $inboundTotalValue = bcmul($inboundQuantity, $inboundCostTWD, 4);
        $newTotalQuantity = bcadd($currentQuantity, $inboundQuantity, 4);
        $newTotalValue = bcadd($currentTotalValue, $inboundTotalValue, 4);
        $newCost = bcdiv($newTotalValue, $newTotalQuantity, 4);
		
        $this->update(['cost' => $newCost]);
    }
	
    public function images()
    {
        return $this->hasMany(ProductImage::class)->orderByDesc('is_primary')->orderBy('id');
    }
}