<?php

namespace App\Models;

use App\Models\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountingRule extends Model
{
    use TenantScoped;
	
    protected $table = 'accounting_rules';

    protected $fillable = [
        'tenant_id', 
        'event_type',
		'name',
        'shop_id', 
        'is_active'
    ];
	
    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(AccountingRuleLine::class);
    }
	
    // 這個關聯保留，但請注意大小寫
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}