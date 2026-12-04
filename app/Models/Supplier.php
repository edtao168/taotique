<?php

namespace App\Models;

use App\Models\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use SoftDeletes, TenantScoped;
	
	protected $fillable = [
        'tenant_id',
        'name',
        'contact_person',
        'phone',
        'default_payment_method',
        'contact_json',
		'notes',
        // 如果未來要擴展多店，建議在此處預留多店關聯欄位，如 shop_id
    ];
	protected $casts = [
		'tenant_id'    => 'integer',
		'contact_json' => 'array', // 自動在 Array 與 JSON 間轉換
	];

    /**
     * 業務邏輯：獲取該供應商提供的商品種類數量
     */
    public function getProductsCountAttribute(): int
    {
        return $this->inventories()->distinct('product_id')->count();
    }
	
	public function purchases(): HasMany
	{
		return $this->hasMany(Purchase::class);
	}
	
    /**
     * 關聯：供應商擁有的庫存紀錄
     */
    public function inventories(): HasMany
    {
        return $this->hasMany(Inventory::class);
    }

}