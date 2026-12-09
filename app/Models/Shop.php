<?php

namespace App\Models;

use App\Models\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Model;

class Shop extends Model
{
    use TenantScoped;
	
    protected $fillable = ['tenant_id', 'name', 'is_active'];
	
    public function warehouses() 
    { 
        return $this->hasMany(Warehouse::class); 
    }
    
    public function tenant() 
    { 
        return $this->belongsTo(Tenant::class); 
    }
	
    public static function getOptions(): array
    {
        return self::where('is_active', true)
            ->orderBy('name') // 👈 加上排序，讓選單順序固定
            ->get(['id', 'name']) // 👈 只取需要的欄位，節省記憶體
            ->map(fn($s) => [
                'id' => $s->id,
                'name' => $s->name
            ])
            ->toArray();
    }
}