<?php // app/Models/Traits/ShopScoped.php

namespace App\Models\Traits;

use Illuminate\Database\Eloquent\Builder;

trait ShopScoped
{
    /**
     * 啟動 ShopScoped Global Scope：
     * 完全依賴 Session，避免呼叫 auth() 造成無限迴圈
     */
    protected static function bootShopScoped(): void
    {
        // 1. 查詢過濾（Global Scope）
        static::addGlobalScope('shop', function (Builder $builder): void {
            
            // 直接從 Session 取得當前店鋪 ID
            $shopId = session('current_shop_id');

            // 如果有值，才加上 where 條件
            if ($shopId) {
                $builder->where($builder->qualifyColumn('shop_id'), $shopId);
            }
        });

        // 2. 新增時若未明確指定 shop_id，自動填入目前操作店鋪
        static::creating(function ($model): void {
            if (empty($model->shop_id)) {
                $shopId = session('current_shop_id');
                if ($shopId) {
                    $model->shop_id = $shopId;
                }
            }
        });
    }

    /**
     * 清除 ShopScoped 的 Global Scope（用於跨店查詢或指定特定店鋪）
     */
    public function scopeWithoutShopScope($query)
    {
        return $query->withoutGlobalScope('shop');
    }

    /**
     * 過濾指定單店資料
     */
    public function scopeForShop($query, $shopId)
    {
        return $query->where($query->qualifyColumn('shop_id'), $shopId);
    }

    /**
     * 過濾多個指定店鋪資料
     */
    public function scopeForShops($query, array $shopIds)
    {
        return $query->whereIn($query->qualifyColumn('shop_id'), $shopIds);
    }
}