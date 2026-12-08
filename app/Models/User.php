<?php // app/Models/User.php

namespace App\Models;

use App\Models\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable, TenantScoped; // 套用租戶隔離 Trait；不套用 ShopScoped 以免建立/編輯人員時覆蓋目標 shop_id

    /**
     * 可批量指派的欄位（已整合原 Partner 個人／聯絡檔案欄位並保留 warehouse_id）
     *
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'shop_id',
        'current_shop_id',
        'warehouse_id',
        'name',
        'email',
        'role',
        'is_active',
        'phone',
        'joined_at',
        'contacts',
        'photo_path',
        'password',
    ];

    /**
     * 序列化時隱藏的敏感欄位
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    /**
     * 欄位型別轉換設定
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'is_active'         => 'boolean',
            'joined_at'         => 'date',
            'contacts'          => 'array',
        ];
    }

    /**
     * 取得使用者姓名縮寫
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->take(2)
            ->map(fn(string $word) => Str::substr($word, 0, 1))
            ->implode('');
    }

    /**
     * 判斷帳號是否可用（停用帳號一律不可登入或操作）
     */
    public function isUsable(): bool
    {
        return (bool) $this->is_active;
    }

    /**
     * 對應 config/acl.php 檢視成本權限
     */
    public function canViewCost(): bool
    {
        if (!$this->isUsable()) {
            return false;
        }

        $permissions = config("acl.roles.{$this->role}", []);
        return in_array('view_cost', $permissions, true);
    }

    /**
     * 獲取使用者當前所屬的業務範圍（營業點與倉庫）
     */
    public function getWorkContext(): array
    {
        return [
            'shop'      => $this->current_shop_id ?? $this->shop_id,
            'warehouse' => $this->warehouse_id,
        ];
    }

    /**
     * 核心權限判斷
     */
    public function hasAbility(string $ability): bool
    {
        if (!$this->isUsable()) {
            return false;
        }

        $permissions = config("acl.roles.{$this->role}", []);
        return in_array($ability, $permissions, true);
    }

    /**
     * 判斷是否可存取敏感財務／成本資料
     */
    public function canAccessFinancialData(): bool
    {
        return $this->hasAbility('view_cost');
    }

    /**
     * 判斷是否為系統管理員
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin' || (bool) ($this->is_admin ?? false);
    }

    /**
     * 判斷是否為店主（Owner）
     */
    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }

    /**
     * 帳號預設所屬的營業點
     */
    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    /**
     * 帳號預設的出貨倉庫
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * 所屬租戶
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * 目前切換操作的營業點
     */
    public function currentShop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'current_shop_id');
    }

    /**
     * 使用者可訪問的營業點關聯（多對多）
     */
    public function shops(): BelongsToMany
    {
        return $this->belongsToMany(Shop::class, 'user_shops');
    }
}