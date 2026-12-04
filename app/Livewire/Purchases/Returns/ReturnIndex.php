<?php
// 檔案路徑：app/Livewire/Purchases/Returns/ReturnIndex.php

namespace App\Livewire\Purchases\Returns;

use App\Models\PurchaseReturn;
use App\Traits\HasProductSearch;
use App\Traits\WithAlert;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class ReturnIndex extends Component
{
    use WithPagination, HasProductSearch, WithAlert;

    public string $search = '';
    public bool $drawer = false;
    public ?PurchaseReturn $selectedReturn = null;

    public function showDetail($id)
    {
        $this->selectedReturn = PurchaseReturn::with([
            'purchase.supplier',
            'items.product',
            'user',
        ])->find($id);

        if (!$this->selectedReturn) {
            $this->showErrorAlert('查詢失敗', '找不到該採購退回單，可能已被移除。');
            return;
        }

        $this->drawer = true;
    }

    /**
     * 執行退貨出庫與自動過帳（合併為單一操作）
     */
    public function submitReturnPost($id)
    {
        try {
            DB::transaction(function () use ($id) {
                $return = PurchaseReturn::where('id', $id)->lockForUpdate()->firstOrFail();

                if ($return->status !== 'pending') {
                    throw new \RuntimeException('只有「待處理」狀態的退貨單可以執行出庫與自動過帳。');
                }

                $return->approve();
                $return->post();
            });

            $this->drawer = false;
            $this->selectedReturn = null;
            $this->resetPage();
            $this->showSuccess('退貨出庫與自動過帳已完成！');
        } catch (\Throwable $e) {
            $this->showErrorAlert('退貨出庫／自動過帳失敗', $e->getMessage());
        }
    }

    public function delete(PurchaseReturn $return)
    {
        if ($return->status === 'completed') {
            $this->showWarningAlert('無法刪除', '已完成自動過帳的單據不可刪除。');
            return;
        }

        try {
            $return->delete();
            $this->drawer = false;
            $this->selectedReturn = null;
            $this->showSuccess('退貨紀錄已刪除。');
        } catch (\Throwable $e) {
            $this->showErrorAlert('刪除退貨紀錄失敗', $e->getMessage());
        }
    }

    public function render()
    {
        $returns = PurchaseReturn::with([
            'purchase.supplier',
            'items.product',
            'user',
        ])
        ->when($this->search, function ($query) {
            $query->where('return_no', 'like', "%{$this->search}%")
                ->orWhereHas('purchase', function ($q) {
                    $q->where('purchase_number', 'like', "%{$this->search}%");
                })
                ->orWhereHas('purchase.supplier', function ($q) {
                    $q->where('name', 'like', "%{$this->search}%");
                });
        })
        ->orderBy('created_at', 'desc')
        ->paginate(15);

        $headers = [
            ['key' => 'return_no', 'label' => '退貨單號', 'class' => 'font-mono'],
            ['key' => 'purchase.purchase_number', 'label' => '原採購單號', 'class' => 'font-mono text-xs'],
            ['key' => 'purchase.supplier.name', 'label' => '供應商'],
            ['key' => 'total_return_amount', 'label' => '退款總額', 'textAlign' => 'text-right'],
            ['key' => 'status', 'label' => '狀態', 'class' => 'text-center'],
            ['key' => 'created_at', 'label' => '退貨日期', 'class' => 'w-32'],
        ];

        return view('livewire.purchases.returns.return-index', [
            'returns' => $returns,
            'headers' => $headers,
        ]);
    }
}