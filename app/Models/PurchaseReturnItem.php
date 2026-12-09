<?php

namespace App\Models;

use App\Models\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;


class PurchaseReturnItem extends Model
{
	use TenantScoped;
	
    protected $fillable = [
        'tenant_id',
		'shop_id',
		'purchase_return_id',
		'purchase_item_id',
        'product_id',
        'quantity',
        'unit_price',
        'subtotal',        
    ];

    protected $casts = [        
		'quantity' 	 => 'decimal:4',
		'unit_price' => 'decimal:4',
		'subtotal'   => 'decimal:4',
			
    ];

    public function purchaseItem(): BelongsTo
		{		
			return $this->belongsTo(PurchaseItem::class, 'purchase_item_id'); 
		}
	
	// 關聯到退單主表
    public function purchasesReturn()
    {
        return $this->belongsTo(PurchaseReturn::class);
    }

    // 關聯到產品
    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}