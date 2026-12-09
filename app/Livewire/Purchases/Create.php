<?php
// 檔案路徑：app/Livewire/Purchases/Create.php

namespace App\Livewire\Purchases;

use App\Enums\WorkflowStatus;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Traits\HasBarcodeScanner;
use App\Traits\HasMultiProductPicker;
use App\Traits\WithAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

class Create extends Component
{
    use HasBarcodeScanner, HasMultiProductPicker, WithAlert;

    public ?Purchase $purchase = null;
    public bool $isEdit = false;
	public bool $isAuto = true;

    #[Url]
	public $supplier_id = null;
    public ?string $payment_method = null;
    public $warehouse_id = 1;
    public $purchase_number;
    public $purchased_at;
    public $currency = 'CNY';
    public $exchange_rate;
    public $shipping_fee = '0.0000';
    public $discount = '0.0000';
    public $tax = '0.0000';
    public $other_fees = '0.0000';
    public $remark;
    public array $items = [];
    public array $productOptions = [];

    public function mount(?Purchase $purchase = null)
	{
		if ($purchase && $purchase->exists) {
			$this->isEdit = true;
			$this->purchase = $purchase;
			$this->supplier_id = $purchase->supplier_id;
			$this->payment_method = $purchase->payment_method;
			$this->warehouse_id = $purchase->warehouse_id;
			$this->purchased_at = $purchase->purchased_at->format('Y-m-d');
			$this->currency = $purchase->currency;
			$this->exchange_rate = $purchase->exchange_rate;
			$this->shipping_fee = (string) ($purchase->shipping_fee ?? '0.0000');
			$this->discount = (string) ($purchase->discount ?? '0.0000');
			$this->tax = (string) ($purchase->tax ?? '0.0000');
			$this->other_fees = (string) ($purchase->other_fees ?? '0.0000');
			$this->remark = $purchase->remark;

			$this->items = $purchase->items->map(fn($item) => [
				'product_id'    => $item->product_id,
				'name'          => $item->product?->full_display_name ?? '',
				'warehouse_id'  => $item->warehouse_id,
				'quantity'      => $item->quantity,
				'foreign_price' => $item->foreign_price,
			])->toArray();
		} else {
			$this->purchase_number = Purchase::generatePurchaseNumber();
			$this->warehouse_id = Warehouse::first()?->id ?? 1;
			$this->purchased_at = now()->format('Y-m-d');
			$this->updateExchangeRate();
			$this->isAuto = Setting::getBool('po_auto_stock_in', true);

			// 若由供應商頁帶入 supplier_id，先驗證是否屬於當前租戶可視範圍，再帶入預設付款方式
			if (!empty($this->supplier_id)) {
				$supplier = Supplier::find($this->supplier_id);
				if ($supplier) {
					$this->supplier_id = $supplier->id;
					$this->updatedSupplierId($supplier->id);
				} else {
					$this->supplier_id = null;
					$this->payment_method = $this->resolveFallbackPaymentMethod();
				}
			} else {
				$this->payment_method = $this->resolveFallbackPaymentMethod();
			}

			$this->addRow();
		}
	}

    /**
     * 選擇供應商時自動讀取 suppliers.default_payment_method；
     * 若未設定則依幣別／設定給預設值
     */
    public function updatedSupplierId($value): void
    {
        if (!$value) {
            return;
        }

        $supplier = Supplier::find($value);
        if ($supplier && !empty($supplier->default_payment_method)) {
            $this->payment_method = $supplier->default_payment_method;
            return;
        }

        $this->payment_method = $this->resolveFallbackPaymentMethod();
    }

    protected function resolveFallbackPaymentMethod(): string
    {
        $configuredDefault = Setting::get('default_po_payment_method');
        if (!empty($configuredDefault)) {
            return (string) $configuredDefault;
        }

        return $this->currency === 'CNY' ? 'wechat_pay' : 'bank_cathay';
    }

    public function updatedCurrency($value)
    {
        $baseCurrency = Setting::get('base_currency', 'TWD');

        if ($value === $baseCurrency) {
            $this->exchange_rate = '1.000000';
        } else {
            $rates = Setting::get('currency_rates', []);
            if (isset($rates[$value])) {
                $this->exchange_rate = $rates[$value];
            } else {
                $this->updateExchangeRate();
            }
        }

        // 若尚未指定供應商預設付款方式，幣別切換時同步調整合理預設
        $supplier = $this->supplier_id ? Supplier::find($this->supplier_id) : null;
        if (!$supplier || empty($supplier->default_payment_method)) {
            $this->payment_method = $this->resolveFallbackPaymentMethod();
        }
    }

    protected function updateExchangeRate()
    {
        $this->exchange_rate = config("business.currencies.{$this->currency}.default_rate", '1.000000');
    }

    public function addRow()
    {
        $this->items[] = [
            'product_id'    => null,
            'name'          => '',
            'warehouse_id'  => $this->warehouse_id ?: (Warehouse::first()?->id ?? 1),
            'quantity'      => 1,
            'foreign_price' => 0,
        ];
        $this->productSearch = '';
        $this->productOptions = [];
        $this->activeRowIndex = count($this->items) - 1;
    }
	
	protected function applyProductPricing(array &$row, Product $product): void
    {
        $row['foreign_price'] = (string) ($product->last_purchase_price ?? '0.0000');
    }

    protected function clearProductPricing(array &$row): void
    {
        $row['foreign_price'] = '0.0000';
    }

    protected function rules()
    {
        $validMethods = implode(',', array_keys(config('business.purchase_methods', [])));

        return [
            'supplier_id'           => 'required|exists:suppliers,id',
            'payment_method'        => "required|string|in:{$validMethods}",
            'warehouse_id'          => 'required|exists:warehouses,id',
            'purchased_at'          => 'required|date',
            'currency'              => 'required|string|max:3',
            'exchange_rate'         => 'required|numeric|min:0.000001',
            'items'                 => 'required|array|min:1',
            'items.*.product_id'    => 'required|exists:products,id',
            'items.*.quantity'      => 'required|numeric|min:0.0001',
            'items.*.foreign_price' => 'required|numeric|min:0',
        ];
    }

    protected function validationAttributes()
    {
        return [
            'supplier_id'           => '供應商',
            'payment_method'        => '付款方式',
            'warehouse_id'          => '倉庫',
            'items'                 => '採購明細',
            'items.*.product_id'    => '商品',
            'items.*.quantity'      => '數量',
            'items.*.foreign_price' => '採購單價',
        ];
    }

    public function save()
    {
        $autoStockIn = $this->isAuto;
		
		try {
            $this->validate();
        } catch (ValidationException $e) {
            $firstError = collect($e->errors())->flatten()->first() ?? '請檢查表單必填欄位。';
            $this->showErrorAlert('表單驗證未通過', $firstError);
            throw $e;
        }

        try {
            $msg = '';

            DB::transaction(function () use (&$msg) {
                $autoStockIn = Setting::getBool('po_auto_stock_in', true);
				
				$shopId = (int) (session('current_shop_id') ?? 1);

                // 確保供應商與倉庫皆屬於當前租戶／店鋪隔離範圍
                Supplier::findOrFail($this->supplier_id);
                Warehouse::findOrFail($this->warehouse_id);

                $purchaseData = [
                    'shop_id'        => $shopId,
					'supplier_id'    => $this->supplier_id,
                    'payment_method' => $this->payment_method,
                    'warehouse_id'   => $this->warehouse_id,
                    'user_id'        => auth()->id() ?? 1,
                    'currency'       => $this->currency,
                    'exchange_rate'  => $this->exchange_rate,
                    'shipping_fee'   => $this->shipping_fee ?: '0.0000',
                    'tax'            => $this->tax ?: '0.0000',
                    'other_fees'     => $this->other_fees ?: '0.0000',
                    'discount'       => $this->discount ?: '0.0000',
                    'purchased_at'   => $this->purchased_at,
                    'remark'         => $this->remark,
                    'subtotal'       => $this->subTotal,
                    'total_amount'   => $this->totalAmount,
                    'total_base'     => $this->totalBase,
                    // 初始先建為 draft，若 autoStockIn 則交由 processInbound 走完整狀態轉換
                    'status'         => WorkflowStatus::DRAFT->value,
                ];

                if ($this->isEdit && $this->purchase) {
                    if (!$this->purchase->isEditable()) {
                        throw new \Exception("此單據狀態為「{$this->purchase->status_label}」，不允許修改。");
                    }

                    $currentPurchase = Purchase::where('id', $this->purchase->id)->lockForUpdate()->firstOrFail();
                    $currentPurchase->update($purchaseData);
                    $currentPurchase->items()->delete();
                    $msg = "採購單 {$currentPurchase->purchase_number} 修改成功";
                } else {
                    $purchaseData['purchase_number'] = $this->purchase_number;
                    $currentPurchase = Purchase::create($purchaseData);
                    $msg = "採購單 {$currentPurchase->purchase_number} 建立成功";
                }

                // 先寫入明細，確保 processInbound 也能讀到完整明細與快照成本
                foreach ($this->items as $item) {
                    $costBase = bcmul((string) $item['foreign_price'], (string) $this->exchange_rate, 4);
                    $subtotalBase = bcmul($costBase, (string) $item['quantity'], 4);

                    $currentPurchase->items()->create([
                        'product_id'    => $item['product_id'],
                        'warehouse_id'  => $item['warehouse_id'] ?? $this->warehouse_id,
                        'quantity'      => $item['quantity'],
                        'foreign_price' => $item['foreign_price'],
                        'cost_base'     => $costBase,
                        'subtotal_base' => $subtotalBase,
                    ]);
                }

                if ($autoStockIn) {
                    $currentPurchase->processInbound();
                    $msg .= "，已入庫並完成自動過帳";
                } else {
                    $msg .= "（待入庫）";
                }
            });

            $this->showSuccess($msg);
            return $this->redirect(route('purchases.index'), navigate: true);
        } catch (\Throwable $e) {
            $this->showErrorAlert('採購單儲存／過帳失敗', $e->getMessage());
        }
    }

    #[Computed]
    public function totalBase(): string
    {
        return bcmul($this->totalAmount, (string) ($this->exchange_rate ?: '0'), 4);
    }

    public function updated($property, $value)
    {
        if (str_contains($property, 'product_id') && $value) {
            $parts = explode('.', $property);
            $index = $parts[1];
            $this->fillProductData($index, $value, 'items');
        }
    }

    public function removeRow($index)
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function onBarcodeScanned(string $barcode, ?int $index = null): void
    {
        $product = $this->findProductByBarcode($barcode);

        if (!$product) {
            $this->showErrorAlert('條碼掃描失敗', "找不到條碼為 {$barcode} 的商品");
            return;
        }

        if ($index !== null && isset($this->items[$index])) {
            $this->items[$index]['product_id'] = $product->id;
            $this->items[$index]['name'] = $product->name;
            $this->items[$index]['foreign_price'] = $product->last_purchase_price ?? 0;
            $this->showSuccess("已選擇商品：{$product->name}");
            $this->refreshProductOptions();
            return;
        }

        foreach ($this->items as $i => $item) {
            if ($item['product_id'] == $product->id) {
                $this->items[$i]['quantity'] = bcadd((string) $this->items[$i]['quantity'], '1', 4);
                $this->showSuccess("已增加 {$product->name} 的數量");
                return;
            }
        }

        $this->items[] = [
            'product_id'    => $product->id,
            'name'          => $product->name,
            'warehouse_id'  => $this->warehouse_id ?: (Warehouse::first()?->id ?? 1),
            'quantity'      => 1,
            'foreign_price' => $product->last_purchase_price ?? 0,
        ];

        $this->showSuccess("已加入商品：{$product->name}");
    }

    #[Computed]
    public function subTotal(): string
    {
        return array_reduce($this->items, function ($carry, $item) {
            $itemSum = bcmul((string) ($item['quantity'] ?? 0), (string) ($item['foreign_price'] ?? 0), 4);
            return bcadd($carry, $itemSum, 4);
        }, '0.0000');
    }

    #[Computed]
    public function totalAmount(): string
    {
        $sum = bcadd($this->subTotal, (string) ($this->shipping_fee ?: 0), 4);
        $sum = bcadd($sum, (string) ($this->tax ?: 0), 4);
        $sum = bcadd($sum, (string) ($this->other_fees ?: 0), 4);
        return bcsub($sum, (string) ($this->discount ?: 0), 4);
    }

    public function render()
	{
		$supplierOptions = Supplier::orderBy('id')
			->get()
			->map(fn($s) => [
				'id'   => $s->id,
				'name' => "[{$s->id}] {$s->name}",
			])
			->values()
			->toArray();

		$paymentMethodOptions = collect(config('business.purchase_methods', []))
			->map(fn($item, $key) => [
				'id'   => $key,
				'name' => $item['name'],
			])
			->values()
			->toArray();

		return view('livewire.purchases.create', [
			'suppliers'            => $supplierOptions,
			'warehouses'           => Warehouse::all(),
			'paymentMethodOptions' => $paymentMethodOptions,
			'isAuto'               => $this->isAuto,
		]);
	}
}