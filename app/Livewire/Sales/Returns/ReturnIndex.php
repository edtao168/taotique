<?php
// 檔案路徑：app/Livewire/Sales/Returns/ReturnIndex.php

namespace App\Livewire\Sales\Returns;

use App\Models\SalesReturn;
use App\Traits\WithAlert;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class ReturnIndex extends Component
{
    use WithPagination, WithAlert;

    public string $search = '';
    public bool $drawer = false;
    public ?SalesReturn $selectedReturn = null;

    public function showDetail($id)
    {
        $this->selectedReturn = SalesReturn::with([
            'sale.customer',
            'items.product',
            'fees',
            'user',
        ])->find($id);

        if (!$this->selectedReturn) {
            $this->showErrorAlert('查詢失敗', '找不到該銷貨退回單，可能已被移除。');
            return;
        }

        $this->drawer = true;
    }

    /**
     * 執行退貨入庫與自動過帳（合併為單一操作）
     */
    public function submitReturnPost($id)
    {
        try {
            DB::transaction(function () use ($id) {
                $return = SalesReturn::where('id', $id)->lockForUpdate()->firstOrFail();

                if ($return->status !== 'pending') {
                    throw new \RuntimeException('只有「待處理」狀態的退貨單可以執行入庫與自動過帳。');
                }

                $return->transitionTo('approved');
                $return->post();
            });

            $this->drawer = false;
            $this->selectedReturn = null;
            $this->resetPage();
            $this->showSuccess('退貨入庫與自動過帳已完成！');
        } catch (\Throwable $e) {
            $this->showErrorAlert('退貨入庫／自動過帳失敗', $e->getMessage());
        }
    }

    public function delete(SalesReturn $return)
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
        $returns = SalesReturn::with([
            'sale.customer',
            'items.product',
            'fees',
            'user',
        ])
        ->when($this->search, function ($query) {
            $query->where('return_no', 'like', "%{$this->search}%")
                ->orWhereHas('sale', function ($q) {
                    $q->where('invoice_number', 'like', "%{$this->search}%");
                })
                ->orWhereHas('sale.customer', function ($q) {
                    $q->where('name', 'like', "%{$this->search}%");
                });
        })
        ->orderBy('created_at', 'desc')
        ->paginate(15);

        $headers = [
            ['key' => 'return_no', 'label' => '退貨單號', 'class' => 'font-mono'],
            ['key' => 'sale.invoice_number', 'label' => '原銷售單號', 'class' => 'font-mono text-xs'],
            ['key' => 'sale.customer.name', 'label' => '客戶名稱'],
            ['key' => 'total_refund_amount', 'label' => '應退金額', 'textAlign' => 'text-right'],
            ['key' => 'status', 'label' => '狀態', 'class' => 'text-center'],
            ['key' => 'created_at', 'label' => '申請時間'],
        ];

        return view('livewire.sales.returns.return-index', [
            'returns' => $returns,
            'headers' => $headers,
        ]);
    }
}