<?php

namespace App\Models;

use App\Models\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Model;

class ProductImage extends Model
{
    use TenantScoped;

    protected $fillable = [
        'tenant_id',
        'product_id', 
        'path', 
        'is_primary'
    ];
	
    protected $casts = [
        'is_primary' => 'boolean',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}