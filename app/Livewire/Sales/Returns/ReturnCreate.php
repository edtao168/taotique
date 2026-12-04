<?php
// 檔案路徑：app/Livewire/Sales/Returns/ReturnCreate.php

namespace App\Livewire\Sales\Returns;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalesReturn;
use App\Models\Warehouse;
use App\Traits\WithAlert;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Component;

class ReturnCreate extends Component
{
    use WithAlert;

    public Sale $sale;
    public $warehouse_id;
    public array $return_items = [];
    public array $fees = [];
    public array $feeTypes = [];
    public ?string $return_reason = null;

    public function mount($sale)
    {
        if ($sale instanceof Sale) {
            $this->sale = $sale->load(['returns', 'customer', 'items.product']);
        } else {
            $this->sale = Sale::with(['returns', 'customer', 'items.product'])
                ->findOrFail($sale);
        }

        $this->feeTypes = config('business.return_fee_types', []);

        foreach ($this->feeTypes as $key => $config) {
            $this->fees[$key] = [
                'fee_type' => $key,
                'amount'   => '0.0000',
                'note'     => $config['name'],
            ];
        }

        $firstItem = $this->sale->items->first();
        $this->warehouse_id = $firstItem ? $firstItem->warehouse_id : ($this->sale->warehouse_id ?? null);
    }

    public function addItemToReturn($saleItemId)
    {
        $saleItem = SaleItem::with('product')->find($saleItemId);

        if (!$saleItem) {
            return;
        }

        foreach ($this->return_items as $item) {
            if ($item['sale_item_id'] == $saleItemId) {
                $this->showWarningAlert('重複加入', '該商品已在退貨清單中。');
                return;
            }
        }

        $unitPrice = (string) $saleItem->price;
        $qty = '1';
        $subtotal = bcmul($unitPrice, $qty, 4);

        $this->return_items[] = [
            'sale_item_id' => $saleItem->id,
            'product_id'   => $saleItem->product_id,
            'name'         => $saleItem->product?->full_display_name ?? '未命名商品',
            'barcode'      => $saleItem->product->barcode,
            'unit_price'   => $saleItem->price,
            'quantity'     => 1,
            'max_qty'      => $saleItem->quantity,
            'subtotal'     => $subtotal,
        ];
    }

    public function removeReturnItem($index)
    {
        if (isset($this->return_items[$index])) {
            $itemName = $this->return_items[$index]['name'];
            unset($this->return_items[$index]);
            $this->return_items = array_values($this->return_items);
            $this->showSuccess("已移除 {$itemName}");
        }
    }

    public function addFee(): void
    {
        $firstKey = array_key_first($this->feeTypes);
        $defaultFeeType = $firstKey ?? 'shipping_fee';

        $this->fees[] = [
            'fee_type' => $defaultFeeType,
            'amount'   => '0.0000',
            'note'     => $this->feeTypes[$defaultFeeType]['name'] ?? '',
        ];
    }

    public function removeFee(int $index): void
    {
        unset($this->fees[$index]);
        $this->fees = array_values($this->fees);
    }

    #[Computed]
    public function itemsTotal(): string
    {
        $total = '0.0000';
        foreach ($this->return_items as $item) {
            $subtotal = bcmul((string) ($item['unit_price'] ?? 0), (string) ($item['quantity'] ?? 0), 4);
            $total = bcadd($total, $subtotal, 4);
        }
        return $total;
    }

    #[Computed]
    public function feesTotal(): string
    {
        $total = '0.0000';
        foreach ($this->fees as $fee) {
            $total = bcadd($total, (string) ($fee['amount'] ?? 0), 4);
        }
        return $total;
    }

    #[Computed]
    public function netRefundTotal(): string
    {
        return bcsub($this->itemsTotal, $this->feesTotal, 4);
    }

    public function save()
    {
        if (empty($this->return_items)) {
            $this->showErrorAlert('無法建立銷貨退回單', '請至少加入一項退回商品。');
            return;
        }

        $this->validate([
            'fees.*.amount' => 'required|numeric',
        ]);

        try {
            $return = null;

            DB::transaction(function () use (&$return) {
                $shopId = (int) ($this->sale->shop_id
                    ?? auth()->user()?->current_shop_id
                    ?? auth()->user()?->shop_id
                    ?? 1);

                $returnNo = SalesReturn::generateReturnNo();

                $return = SalesReturn::create([
                    'shop_id'             => $shopId,
                    'sale_id'             => $this->sale->id,
                    'warehouse_id'        => $this->warehouse_id ?? $this->sale->warehouse_id,
                    'return_no'           => $returnNo,
                    'items_total_amount'  => $this->itemsTotal,
                    'fees_total_amount'   => $this->feesTotal,
                    'total_refund_amount' => $this->netRefundTotal,
                    'return_reason'       => $this->return_reason,
                    'created_by'          => auth()->id() ?? 1,
                    'status'              => 'pending',
                ]);

                foreach ($this->fees as $fee) {
                    if (bccomp((string) ($fee['amount'] ?? 0), '0', 4) !== 0) {
                        $return->fees()->create([
                            'shop_id'  => $shopId,
                            'fee_type' => $fee['fee_type'],
                            'amount'   => $fee['amount'],
                            'note'     => $fee['note'],
                        ]);
                    }
                }

                foreach ($this->return_items as $item) {
                    $return->items()->create([
                        'shop_id'      => $shopId,
                        'product_id'   => $item['product_id'],
                        'sale_item_id' => $item['sale_item_id'],
                        'quantity'     => $item['quantity'],
                        'unit_price'   => $item['unit_price'],
                        'subtotal'     => bcmul((string) $item['unit_price'], (string) $item['quantity'], 4),
                    ]);
                }

                $return->updateTotals();
            });

            $this->showSuccess("銷貨退回單 {$return->return_no} 已建立，請等待審核。");
            return $this->redirect(route('sales.returns.index'), navigate: true);
        } catch (\Throwable $e) {
            $this->showErrorAlert('儲存銷貨退回單失敗', $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.sales.returns.return-create', [
            'warehouses' => Warehouse::all(),
        ]);
    }
}