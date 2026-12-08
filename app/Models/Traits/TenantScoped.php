<?php // app/Models/Traits/TenantScoped.php

namespace App\Models\Traits;

use Illuminate\Database\Eloquent\Builder;

trait TenantScoped
{
    protected static function bootTenantScoped(): void
    {
        // 1. 自動寫入 tenant_id
        static::creating(function ($model): void {
            if (empty($model->tenant_id)) {
                $model->tenant_id = self::resolveCurrentTenantId();
            }
        });

        // 2. 自動隔離：完全依賴 session，避免呼叫 auth() 造成死循環
        static::addGlobalScope('tenant', function (Builder $builder): void {
            $tenantId = self::resolveCurrentTenantId();
            
            // 只有當 tenantId 存在時才過濾
            if ($tenantId) {
                $builder->where($builder->qualifyColumn('tenant_id'), $tenantId);
            }
        });
    }

    /**
     * 解析當前租戶 ID
     * HTTP：讀 session('tenant_id')
     * CLI (tinker/queue)：Fallback 到 1 或 null
     */
    private static function resolveCurrentTenantId(): ?int
    {
        if (!request()->hasSession()) {
            return null; // CLI 環境下預設不過濾（或你可以改回傳 1）
        }

        return session('tenant_id') ? (int) session('tenant_id') : null;
    }
}