<?php
// 檔案路徑：app/Livewire/Suppliers/Index.php

namespace App\Livewire\Suppliers;

use App\Models\Supplier;
use App\Traits\WithAlert;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination, WithAlert;

    public string $search = '';
    public bool $drawer = false;
    public bool $isReadOnly = false;
    public array $purchaseRecords = [];

    // 表單欄位
    public ?Supplier $editingSupplier = null;
    public string $name = '';
    public string $contact_person = '';
    public string $phone = '';
    public ?string $default_payment_method = null;
    public array $contact_json = [
        'wechat' => '',
        'line' => '',
        'other' => '',
    ];
    public string $notes = '';

    protected function rules(): array
    {
        $validMethods = array_keys(config('business.purchase_methods', []));

        return [
            'name'                   => 'required|string|max:255|unique:suppliers,name,' . ($this->editingSupplier->id ?? 'NULL'),
            'contact_person'         => 'nullable|string|max:255',
            'phone'                  => 'nullable|string|max:255',
            'default_payment_method' => ['nullable', 'string', 'max:50', Rule::in($validMethods)],
            'contact_json.wechat'    => 'nullable|string|max:255',
            'contact_json.line'      => 'nullable|string|max:255',
            'contact_json.other'     => 'nullable|string|max:255',
            'notes'                  => 'nullable|string',
        ];
    }

    public function showCreate()
    {
        $this->isReadOnly = false;
        $this->reset([
            'name',
            'contact_person',
            'phone',
            'default_payment_method',
            'editingSupplier',
            'contact_json',
            'notes',
            'purchaseRecords',
        ]);
        $this->drawer = true;
    }
	
	/**
     * 編輯供應商
     */
    public function edit(Supplier $supplier)
    {
        $this->isReadOnly = false;
        $this->loadSupplier($supplier);
        $this->drawer = true;
    }
	
	/**
     * 顯示詳情並載入最近採購紀錄
     */
    public function showDetails($id)
    {
        $this->isReadOnly = true;

        $supplier = Supplier::with(['inventories' => function ($q) {
            $q->with('product')->latest()->limit(5);
        }])->findOrFail($id);

        $this->loadSupplier($supplier);

        $this->purchaseRecords = $supplier->inventories->map(function ($inv) {
            return [
                'product_name' => $inv->product->name ?? '未知商品',
                'quantity'     => $inv->quantity,
                'cost'         => $inv->cost_twd,
                'date'         => $inv->created_at->format('Y-m-d'),
                'id'           => $inv->id,
            ];
        })->toArray();

        $this->drawer = true;
    }

    protected function loadSupplier(Supplier $supplier)
    {
        $this->editingSupplier = $supplier;
        $this->name = $supplier->name;
        $this->contact_person = $supplier->contact_person ?? '';
        $this->phone = $supplier->phone ?? '';
        $this->default_payment_method = $supplier->default_payment_method;
        $this->contact_json = array_merge(
            ['wechat' => '', 'line' => '', 'other' => ''],
            $supplier->contact_json ?? []
        );
        $this->notes = $supplier->notes ?? '';
    }

    public function save()
    {
        if ($this->isReadOnly) {
            return;
        }

        $this->validate();

        try {
            $dbData = [
                'name'                   => $this->name,
                'contact_person'         => $this->contact_person,
                'phone'                  => $this->phone,
                'default_payment_method' => $this->default_payment_method ?: null,
                'contact_json'           => $this->contact_json,
                'notes'                  => $this->notes,
            ];

            if ($this->editingSupplier) {
                $this->editingSupplier->update($dbData);
                $this->showSuccess('供應商已更新');
            } else {
                Supplier::create($dbData);
                $this->showSuccess('供應商已建立');
            }

            $this->drawer = false;
        } catch (\Throwable $e) {
            $this->showErrorAlert('儲存供應商失敗', $e->getMessage());
        }
    }

    public function delete(Supplier $supplier)
    {
        if ($supplier->inventories()->exists()) {
            $this->showWarningAlert('無法刪除', '該供應商已有庫存紀錄，無法刪除。');
            return;
        }

        try {
            $supplier->delete();
            $this->showSuccess('供應商資料已移除');
        } catch (\Throwable $e) {
            $this->showErrorAlert('刪除供應商失敗', $e->getMessage());
        }
    }

    public function render()
    {
        $headers = [
            ['key' => 'id', 'label' => '#', 'class' => 'w-16'],
            ['key' => 'name', 'label' => '供應商名稱'],
            ['key' => 'contact_person', 'label' => '聯繫人'],
            ['key' => 'phone', 'label' => '電話'],
            ['key' => 'stocked_in_count', 'label' => '入庫次數', 'class' => 'text-right'],
            ['key' => 'inventories_sum_cost', 'label' => '累計採購 (TWD)', 'class' => 'text-right text-red-500'],
        ];

        $suppliers = Supplier::query()
			->when($this->search, function ($q) {
				$q->where('name', 'like', "%{$this->search}%")
					->orWhere('phone', 'like', "%{$this->search}%");
			})
			->withCount([
				'purchases as stocked_in_count' => fn($q) => $q->whereNotNull('stocked_in_at'),
			])
			->withSum('inventories', 'cost')
			->orderBy('id')
			->paginate(10);

        $paymentMethodOptions = collect(config('business.purchase_methods', []))
            ->map(fn($item, $key) => [
                'id'   => $key,
                'name' => $item['name'],
            ])
            ->values()
            ->toArray();

        return view('livewire.suppliers.index', [
            'suppliers'            => $suppliers,
            'headers'              => $headers,
            'paymentMethodOptions' => $paymentMethodOptions,
        ]);
    }
}