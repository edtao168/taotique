<?php
// 檔案路徑：app/Livewire/Purchases/Returns/ReturnCreate.php

namespace App\Livewire\Purchases\Returns;

use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Warehouse;
use App\Traits\HasProductSearch;
use App\Traits\WithAlert;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Component;

class ReturnCreate extends Component
{
    use HasProductSearch, WithAlert;

    public Purchase $purchase;
    public $warehouse_id;
    public string $return_reason = '';
    public array $return_items = [];
    public $shipping_fee = 0;
    public $other_fees = 0;

    public function mount($purchase)
    {
        if ($purchase instanceof Purchase) {
            $this->purchase = $purchase->load(['items.product', 'supplier']);
        } else {
            $this->purchase = Purchase::with(['items.product', 'supplier'])
                ->findOrFail($purchase);
        }

        $firstItem = $this->purchase->items->first();
        $this->warehouse_id = $firstItem ? $firstItem->warehouse_id : ($this->purchase->warehouse_id ?? Warehouse::first()?->id);
    }

    public function updatedReturnItems($value, $key)
    {
        if (str_ends_with($key, '.quantity')) {
            $index = (int) explode('.', $key)[0];
            if (!isset($this->return_items[$index])) {
                return;
            }

            $item = $this->return_items[$index];
            $maxQty = (string) ($item['max_quantity'] ?? $item['quantity'] ?? 0);
            $qty = (string) ($item['quantity'] ?: 0);

            if (bccomp($qty, $maxQty, 4) > 0) {
                $this->return_items[$index]['quantity'] = $maxQty;
                $qty = $maxQty;
                $this->showWarningAlert('退貨數量已達上限', "退貨數量不可超過原採購數量（{$maxQty}）。");
            }

            $this->return_items[$index]['subtotal'] = bcmul(
                $qty,
                (string) ($item['foreign_price'] ?? 0),
                4
            );
        }
    }

    public function addItemToReturn($productId)
    {
        $purchaseItem = $this->purchase->items()->where('product_id', $productId)->first();

        if (!$purchaseItem) {
            return;
        }

        foreach ($this->return_items as $item) {
            if ($item['product_id'] == $productId) {
                $this->showWarningAlert('重複加入', '商品已在退貨清單中。');
                return;
            }
        }

        $this->return_items[] = [
            'product_id'       => $productId,
            'purchase_item_id' => $purchaseItem->id,
            'product_name'     => $purchaseItem->product->full_display_name,
            'max_quantity'     => (string) $purchaseItem->quantity,
            'quantity'         => $purchaseItem->quantity,
            'foreign_price'    => $purchaseItem->foreign_price,
            'unit_price'       => $purchaseItem->unit_price,
            'subtotal'         => bcmul((string) $purchaseItem->quantity, (string) $purchaseItem->foreign_price, 4),
        ];
    }

    public function removeReturnItem($index)
    {
        if (isset($this->return_items[$index])) {
            $itemName = $this->return_items[$index]['product_name'];
            unset($this->return_items[$index]);
            $this->return_items = array_values($this->return_items);
            $this->showSuccess("已移除 {$itemName}");
        }
    }

    #[Computed]
    public function itemsTotalAmount(): string
    {
        return array_reduce(
            $this->return_items,
            fn($carry, $item) => bcadd($carry, (string) ($item['subtotal'] ?? 0), 4),
            '0.0000'
        );
    }

    #[Computed]
    public function totalReturnAmount(): string
    {
        $total = $this->itemsTotalAmount;
        $total = bcadd($total, (string) ($this->shipping_fee ?: 0), 4);
        $total = bcadd($total, (string) ($this->other_fees ?: 0), 4);
        return $total;
    }

    public function save()
    {
        if (empty($this->return_items)) {
            $this->showErrorAlert('無法建立退貨單', '請至少加入一項退回商品。');
            return;
        }

        try {
            $return = null;

            DB::transaction(function () use (&$return) {
                $shopId = $this->purchase->shop_id
                    ?? auth()->user()?->current_shop_id
                    ?? auth()->user()?->shop_id
                    ?? 1;

                $returnNo = PurchaseReturn::generatePurchaseReturnNumber();

                $return = PurchaseReturn::create([
                    'shop_id'             => $shopId,
                    'purchase_id'         => $this->purchase->id,
                    'warehouse_id'        => $this->warehouse_id ?? $this->purchase->warehouse_id,
                    'return_no'           => $returnNo,
                    'exchange_rate'       => $this->purchase->exchange_rate,
                    'items_total_amount'  => $this->itemsTotalAmount,
                    'fees_total_amount'   => bcadd((string) ($this->shipping_fee ?: 0), (string) ($this->other_fees ?: 0), 4),
                    'total_return_amount' => $this->totalReturnAmount,
                    'reason'              => $this->return_reason ?: null,
                    'created_by'          => auth()->id() ?? 1,
                    'status'              => 'pending',
                ]);

                foreach ($this->return_items as $item) {
                    $return->items()->create([
                        'shop_id'          => $shopId,
                        'purchase_item_id' => $item['purchase_item_id'],
                        'product_id'       => $item['product_id'],
                        'quantity'         => $item['quantity'],
                        'unit_price'       => $item['foreign_price'],
                        'subtotal'         => $item['subtotal'],
                    ]);
                }
            });

            $this->showSuccess("採購退回單 {$return->return_no} 已建立");
            return $this->redirect(route('purchases.index'), navigate: true);
        } catch (\Throwable $e) {
            $this->showErrorAlert('儲存採購退回單失敗', $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.purchases.returns.return-create', [
            'warehouses' => Warehouse::all(),
        ]);
    }
}