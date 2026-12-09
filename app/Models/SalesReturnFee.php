<?php // app/Models/SalesReturnFee.php

namespace App\Models;

use App\Models\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesReturnFee extends Model
{
    use TenantScoped;

    protected $fillable = [
        'tenant_id',
		'shop_id',
        'sales_return_id',
        'fee_type',
        'amount',
        'note'
    ];

    protected $casts = [
        'amount' => 'decimal:4', // 數值嚴謹性
    ];

    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class);
    }
}