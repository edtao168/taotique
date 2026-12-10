<?php

namespace App\Models;

use App\Models\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use SoftDeletes, TenantScoped;
	
    // 👈 移除 'wechat'
    protected $fillable = ['name', 'is_active', 'phone', 'email', 'address', 'notes'];

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function getTotalSpentAttribute(): string
    {
        $total = $this->total_spent_sum ?? '0';
        return bcadd((string)$total, '0', 2);
    }
	
    public static function getOptions(): array
    {
        return self::where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn($c) => [
                'id'   => $c->id,
                'name' => $c->name,
            ])
            ->toArray();
    }
}