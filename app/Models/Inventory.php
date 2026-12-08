<?php

namespace App\Models;

use App\Models\InventoryMovement;
use App\Models\Traits\ShopScoped;
use App\Models\Traits\TenantScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class Inventory extends Model
{
    use TenantScoped, ShopScoped;

    // 開放 Mass Assignment
    protected $guarded = [];
	
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'cost' => 'decimal:4',
        ];
    }
	
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
	
    public function adjustQuantity(float $amount, string $type, $reference = null, string $remark = null)
    {
        return DB::transaction(function () use ($amount, $type, $reference, $remark) {
            // 1. 更新當前庫存量
            $this->increment('quantity', $amount);

            // 2. 寫入流水帳
            return InventoryMovement::create([
                'product_id' => $this->product_id,
                'warehouse_id' => $this->warehouse_id,
                'quantity' => $amount,
                'type' => $type,
                'reference_type' => $reference ? get_class($reference) : null,
                'reference_id' => $reference ? $reference->id : null,
                'user_id' => auth()->id(),
                'remark' => $remark,
            ]);
        });
    }
}