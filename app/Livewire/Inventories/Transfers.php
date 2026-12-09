<?php // app/Livewire/Inventories/Transfers.php

namespace App\Livewire\Inventories;

use App\Models\Product;
use App\Models\Warehouse;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Traits\HasSingleProductPicker;
use App\Traits\WithAlert;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class Transfers extends Component
{
    use HasSingleProductPicker, WithAlert;

    public ?int $from_warehouse_id = null;
    public ?int $to_warehouse_id = null;
    public ?int $product_id = null;
    public string $product_name = '';
    public string $quantity = '1.0000'; 
    public string $remark = '';

    public function mount()
    {
        $this->refreshProductOptions(); 
    }

    public function updatedProductId($value)
    {
        if ($value) {
            $product = Product::find($value);
            $this->product_name = $product ? $product->full_display_name : '';
        } else {
            $this->product_name = '';
        }
        $this->productSearch = '';
    }

    public function transfer()
    {
        $this->validate([
            'from_warehouse_id' => 'required|different:to_warehouse_id',
            'to_warehouse_id' => 'required',
            'product_id' => 'required',
            'quantity' => 'required|numeric|min:0.0001',
        ]);

        try {
            $shopId = (int) (session('current_shop_id') ?? 1);

            DB::transaction(function () use ($shopId) {
                // 1. 鎖定來源庫存（ShopScoped 會自動過濾 shop_id，不需手動加 where）
                $sourceInv = Inventory::where('warehouse_id', $this->from_warehouse_id)
                    ->where('product_id', $this->product_id)
                    ->lockForUpdate()
                    ->first();

                // 2. 庫存不足防呆
                if (!$sourceInv || bccomp($sourceInv->quantity, $this->quantity, 4) === -1) {
                    $currentStock = $sourceInv->quantity ?? '0.0000';
                    throw new \RuntimeException("來源倉庫存不足！(目前: " . number_format((float)$currentStock, 2) . ")");
                }

                // 3. 扣減來源庫存
                $sourceInv->quantity = bcsub($sourceInv->quantity, $this->quantity, 4);
                $sourceInv->save();

                // 4. 增加目標庫存（ShopScoped 自動補 shop_id）
                $targetInv = Inventory::where('warehouse_id', $this->to_warehouse_id)
                    ->where('product_id', $this->product_id)
                    ->lockForUpdate()
                    ->first();

                if (!$targetInv) {
                    $targetInv = new Inventory();
                    $targetInv->warehouse_id = $this->to_warehouse_id;
                    $targetInv->product_id = $this->product_id;
                    $targetInv->quantity = '0.0000';
                }

                $targetInv->quantity = bcadd($targetInv->quantity, $this->quantity, 4);
                $targetInv->save();

                // 5. 紀錄異動流水
                $logBase = [
                    'product_id' => $this->product_id,
                    'user_id'    => auth()->id(),
                    'shop_id'    => $shopId,
                    'type'       => 'transfer',
                ];

                InventoryMovement::create(array_merge($logBase, [
                    'warehouse_id' => $this->from_warehouse_id,
                    'quantity'     => bcmul($this->quantity, '-1', 4),
                    'remark'       => "撥至倉庫 ID: {$this->to_warehouse_id}. {$this->remark}",
                ]));

                InventoryMovement::create(array_merge($logBase, [
                    'warehouse_id' => $this->to_warehouse_id,
                    'quantity'     => $this->quantity,
                    'remark'       => "從倉庫 ID: {$this->from_warehouse_id} 撥入. {$this->remark}",
                ]));
            });

            $this->showSuccess("調撥完成");
            
            $this->reset(['quantity', 'remark']);
            $this->resetProduct(); 

        } catch (\Exception $e) {
            $this->showErrorAlert('調撥失敗', $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.inventories.transfers', [
            'warehouses' => Warehouse::all(),
        ]);
    }
}