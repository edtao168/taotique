<?php

namespace App\Models;

use App\Models\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Account extends Model
{
    use TenantScoped;
	
    protected $table = 'accounts';

    protected $fillable = [
        'tenant_id',
        'shop_id',
        'code',
        'name',
        'type',
        'parent_id',
        'level',
        'is_monetary',
        'currency',
        'account_number',
        'is_active',
    ];

    protected $casts = [
        'is_monetary' => 'boolean',
        'is_active' => 'boolean',
        'level' => 'integer',
    ];

    /**
     * 科目類型對照表（中央定義）
     */
    public static function typeLabels(): array
    {
        return [
            'asset' => '資產',
            'liability' => '負債',
            'equity' => '權益',
            'cost' => '成本',
            'profit' => '損益',
        ];
    }

    public function getTypeLabelAttribute(): string
    {
        return self::typeLabels()[$this->type] ?? $this->type;
    }

    public static function typeOptions(): array
    {
        return self::typeLabels();
    }

    /**
     * 取得顯示名稱（依層級縮排）
     */
    public function getDisplayNameAttribute(): string
    {
        // 改用全形空白，避免在 Blade 中被轉義成 &nbsp;
        $indent = str_repeat('　', ($this->level - 1) * 2); 
        return $indent . e($this->name);
    }

    /**
     * 取得純文字顯示名稱（用於下拉選單）
     */
    public function getIndentedNameAttribute(): string
    {
        $indent = str_repeat('—', ($this->level - 1) * 2);
        return $indent . $this->name;
    }

    // ==============================================
    // 關聯
    // ==============================================

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Account::class, 'parent_id');
    }

    public function accountingRuleLines(): HasMany
    {
        return $this->hasMany(AccountingRuleLine::class, 'account_id');
    }

    public function journalItems(): HasMany
    {
        return $this->hasMany(JournalItem::class, 'account_id');
    }

    // ==============================================
    // 輔助方法（核心）
    // ==============================================

    public function getFullNameAttribute(): string
    {
        return "{$this->code} - {$this->name}";
    }

    public function isIncomeAccount(): bool
    {
        if ($this->type !== 'profit') {
            return false;
        }
        
        return str_starts_with($this->code, '5001') ||
               str_starts_with($this->code, '5002') ||
               str_starts_with($this->code, '5051');
    }

    public function isExpenseAccount(): bool
    {
        if ($this->type !== 'profit') {
            return false;
        }
        
        return str_starts_with($this->code, '5601') ||
               str_starts_with($this->code, '6602') ||
               str_starts_with($this->code, '6603') ||
               str_starts_with($this->code, '6401') ||
               str_starts_with($this->code, '5101');
    }

    public function isProfitLossAccount(): bool
    {
        return $this->isIncomeAccount() || $this->isExpenseAccount();
    }

    public function isMonetaryAccount(): bool
    {
        if ($this->is_monetary) {
            return true;
        }
        
        return str_starts_with($this->code, '1001') ||
               str_starts_with($this->code, '1002') ||
               str_starts_with($this->code, '1012');
    }

    public function isAssetAccount(): bool
    {
        return $this->type === 'asset';
    }

    public function isLiabilityAccount(): bool
    {
        return $this->type === 'liability';
    }

    public function isEquityAccount(): bool
    {
        return $this->type === 'equity';
    }

    public function isCostAccount(): bool
    {
        return $this->type === 'cost';
    }

    public function getNormalBalance(): string
    {
        return match($this->type) {
            'asset', 'cost', 'expense' => 'debit',
            'liability', 'equity', 'revenue' => 'credit',
            'profit' => $this->isIncomeAccount() ? 'credit' : 'debit',
            default => 'debit',
        };
    }

    public function getUsageHint(): string
    {
        return match(true) {
            $this->isIncomeAccount() => '收入科目，正常餘額在貸方。當您收到款項時使用。',
            $this->isExpenseAccount() => '費用科目，正常餘額在借方。當您支付費用時使用。',
            $this->isMonetaryAccount() => '資金帳戶，用來記錄現金、銀行存款、電子支付。',
            $this->isAssetAccount() => '資產科目，正常餘額在借方。',
            $this->isLiabilityAccount() => '負債科目，正常餘額在貸方。',
            $this->isEquityAccount() => '權益科目，正常餘額在貸方。',
            $this->isCostAccount() => '成本科目，正常餘額在借方。',
            default => '一般會計科目',
        };
    }

    /**
     * 驗證此科目是否適用於指定的業務類型
     * 
     * @param string $eventType 業務類型 (如 'retail_sale', 'online_sale', 'expense')
     * @param array $options 選項
     * @throws \RuntimeException
     */
    public function validateForEventType(string $eventType, array $options = []): void
    {
        // 只檢查費用/成本/損益科目
        if (!in_array($this->type, ['cost', 'profit'])) {
            return;
        }
        
        // 取得該業務類型的規則（自動套用 TenantScoped）
        $rule = AccountingRule::where('event_type', $eventType)
            ->where('is_active', true)
            ->first();
        
        if (!$rule) {
            $eventLabel = $this->getEventTypeLabel($eventType);
            throw new \RuntimeException("業務類型「{$eventLabel}」尚未設定過帳規則");
        }
        
        // 檢查此科目是否在該規則中
        $hasRule = $rule->lines()->where('account_id', $this->id)->exists();
            
        if (!$hasRule) {
            $eventLabel = $this->getEventTypeLabel($eventType);
            throw new \RuntimeException("科目「{$this->name}」不適用於「{$eventLabel}」業務");
        }
    }

    /**
     * 取得業務類型的中文標籤
     */
    protected function getEventTypeLabel(string $eventType): string
    {
        return match($eventType) {
            'retail_sale' => '實體店銷售',
            'online_sale' => '線上銷售',
            'expense' => '費用支出',
            'purchase' => '採購進貨',
            default => $eventType,
        };
    }
}