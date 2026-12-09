<?php

namespace App\Models;

use App\Models\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseItem extends Model
{
	use TenantScoped;
	
    /**
     * 允許批次賦值的欄位
     */
    protected $fillable = [        
        'tenant_id',
		'purchase_id',
        'product_id',
        'warehouse_id',
        'quantity',
        'foreign_price',
        'cost_base',
        'subtotal_base',
    ];

    /**
     * 數值嚴謹性規範：強制轉換為 4 位小數的字串以利 BCMath 運算
     */
    protected function casts(): array
    {
        return [
            'quantity'      => 'decimal:4',
            'foreign_price' => 'decimal:4',
            'cost_base'     => 'decimal:4',
            'subtotal_base' => 'decimal:4',			
        ];
    }

    /**
     * 關聯：所屬採購單
     */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /**
     * 關聯：對應商品
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
	
	/**
     * 關聯：對應倉庫
     */
	 public function warehouse()
	{
		return $this->belongsTo(Warehouse::class);
	}
}