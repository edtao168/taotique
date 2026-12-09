<?php

namespace App\Models;

use App\Models\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Setting extends Model
{
    use TenantScoped;

    // 移除 $primaryKey = 'key'，讓 Laravel 使用預設的 id
    public $timestamps = true;
    protected $fillable = ['key', 'tenant_id', 'shop_id', 'user_id', 'value', 'group', 'type', 'description'];
    
    protected $casts = [
        'value' => 'json',
    ];

    /**
     * 通用取得設定值
     */
    public static function get(string $key, $default = null)
    {
        $tenantId = session('tenant_id') ?? auth()->user()?->tenant_id ?? 'default';
        $cacheKey = "setting_tenant_{$tenantId}_{$key}";
        
        return Cache::remember($cacheKey, 3600, function () use ($key, $default) {
            // TenantScoped 會自動過濾 tenant_id
            $setting = self::where('key', $key)->first();
            
            if (!$setting) {
                return $default;
            }
            
            $value = $setting->value;
            $type = $setting->type ?? 'string';
            
            return match($type) {
                'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                'integer' => (int) $value,
                'float'   => (float) $value,
                default   => $value, // json 陣列與 string 字串由 cast 處理
            };
        });
    }
    
    /**
     * 解碼儲存的值 (保留原本的方法，供外部呼叫)
     */
    public function getDecodedValue($default = null)
    {
        $rawValue = $this->attributes['value'] ?? null;
        
        if (is_null($rawValue)) {
            return $default;
        }
        
        $decoded = json_decode($rawValue, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return $rawValue;
        }
        
        $value = $decoded;
        $type = $this->type ?? 'string';
        
        switch ($type) {
            case 'boolean':
                return filter_var($value, FILTER_VALIDATE_BOOLEAN);
            case 'integer':
                return (int) $value;
            case 'float':
                return (float) $value;
            case 'json':
                return $value;
            case 'string':
            default:
                return (string) $value;
        }
    }
    
    /**
     * 更新設定值
     */
    public static function updateValue(string $key, $value)
    {
        return DB::transaction(function () use ($key, $value) {
            $setting = self::where('key', $key)->lockForUpdate()->first();
            
            $type = self::detectType($value);
            
            if ($setting) {
                $setting->value = $value;
                $setting->type = $type;
                $setting->save();
            } else {
                $setting = self::create([
                    'key' => $key,
                    'value' => $value,
                    'type' => $type,
                    'group' => 'core'
                ]);
            }
            
            $tenantId = session('tenant_id') ?? auth()->user()?->tenant_id ?? 'default';
            Cache::forget("setting_tenant_{$tenantId}_{$key}");
            
            if ($setting->group) {
                Cache::forget("setting.{$setting->group}.{$key}");
            }
            
            return $setting;
        });
    }
    
    /**
     * 自動偵測值的類型
     */
    private static function detectType($value): string
    {
        if (is_bool($value)) {
            return 'boolean';
        }
        if (is_int($value)) {
            return 'integer';
        }
        if (is_float($value)) {
            return 'float';
        }
        if (is_array($value)) {
            return 'json';
        }
        return 'string';
    }
    
    /**
     * 取得布林值
     */
    public static function getBool(string $key, bool $default = false): bool
    {        
        return filter_var(self::get($key, $default), FILTER_VALIDATE_BOOLEAN);
    }
    
    /**
     * 檢查功能是否啟用
     */
    public static function isEnabled(string $key): bool
    {
        return self::getBool($key, false);
    }    
}