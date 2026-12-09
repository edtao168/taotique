<?php // app/Models/SalesReturnItem.php

namespace App\Models;

use App\Models\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesReturnItem extends Model
{
    use TenantScoped; // 避免越權漏洞
	
	protected $fillable = [
        'tenant_id',
		'shop_id',
        'sales_return_id', 
        'sale_item_id',
        'product_id', 
        'quantity', 
        'unit_price', 
        'subtotal', 
        'is_restock',
    ];
    
    protected $casts = [        
		'quantity' 	 => 'decimal:4',
		'unit_price' => 'decimal:4',
		'subtotal'   => 'decimal:4',
		'is_restock' => 'boolean',
    ];

    public function saleItem(): BelongsTo
	{		
		return $this->belongsTo(SaleItem::class, 'sale_item_id'); 
	}
	
	// 關聯到退單主表
    public function salesReturn()
    {
        return $this->belongsTo(SalesReturn::class);
    }

    // 關聯到產品
    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}