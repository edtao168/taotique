<?php
// 檔案路徑：app/Livewire/Sales/Index.php

namespace App\Livewire\Sales;

use App\Enums\WorkflowStatus;
use App\Models\Inventory;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Warehouse;
use App\Services\Analytics\SalesAnalyticsService;
use App\Traits\WithAlert;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination, WithAlert;

    public string $search = '';
    public bool $drawer = false;
    public ?Sale $selectedSale = null;
    public $selectedWarehouse = null;
    public $warehouses = [];
    public $dateRange = 'month';

    public function mount()
    {
        $this->warehouses = Warehouse::where('is_active', true)
            ->orderBy('id', 'asc')
            ->get();

        $this->selectedWarehouse = $this->selectedWarehouse ?? null;

        if (empty($this->dateRange)) {
            $this->dateRange = 'month';
        }
    }

    public function updatedSelectedWarehouse($value)
    {
        $this->resetPage();
    }

    public function showDetail($id)
    {
        $this->selectedSale = Sale::with(['customer', 'items.product', 'user', 'shop', 'warehouse', 'fees'])->find($id);

        if (!$this->selectedSale) {
            $this->showErrorAlert('查詢失敗', '找不到該銷售單據，可能已被移除。');
            return;
        }

        $this->drawer = true;
    }

	/**
     * 執行銷售單出庫審核
     */
    public function submitStockOut(int $saleId)
    {
        try {
            $sale = DB::transaction(function () use ($saleId) {
                $sale = Sale::lockForUpdate()->find($saleId);

                if (!$sale) {
                    throw new \RuntimeException('找不到該銷售單據。');
                }

                $allowNegative = (bool) Setting::get('allow_negative_inventory', false);
                $sale->processStockOut($allowNegative);

                return $sale;
            });

            $this->drawer = false;
            $this->selectedSale = null;
            $this->showSuccess("銷售單 {$sale->invoice_number} 已完成出庫與自動過帳！");
        } catch (\Throwable $e) {
            logger()->error("銷售單 {$saleId} 出庫與自動過帳失敗: " . $e->getMessage());
            $this->showErrorAlert('出庫與自動過帳失敗', $e->getMessage());
        }
    }

	/**
	 * 🚨 管理員專用：撤銷出庫
	 */
	public function reverseStockOut(int $saleId)
    {
        try {
            if (!auth()->user()?->isAdmin()) {
                throw new \RuntimeException('只有管理員可以執行此操作');
            }

            $sale = Sale::findOrFail($saleId);

            if (!$sale->stocked_out_at) {
                throw new \RuntimeException('此訂單尚未出庫，無需撤銷');
            }

            $sale->reverseStockOut();

            $this->selectedSale = $sale->fresh(['customer', 'items.product', 'user', 'shop', 'warehouse', 'fees']);
            $this->drawer = true;
            $this->showSuccess("銷售單 {$sale->invoice_number} 已撤銷出庫並回復草稿狀態！");
        } catch (\Throwable $e) {
            $this->showErrorAlert('撤銷出庫失敗', $e->getMessage());
        }
    }

    public function delete($id)
    {
        try {
            DB::transaction(function () use ($id) {
                $sale = Sale::with(['items', 'fees'])->lockForUpdate()->find($id);

                if (!$sale) {
                    throw new \RuntimeException('找不到該單據，可能已被其他操作員刪除。');
                }

                if ($sale->hasReturnRecords()) {
                    throw new \RuntimeException('此銷售單已有衍生退貨紀錄，禁止刪除。');
                }

                if ($sale->stocked_out_at) {
                    throw new \RuntimeException('已出庫的銷售單禁止刪除。');
                }

                if (!in_array($sale->status, [WorkflowStatus::DRAFT, WorkflowStatus::APPROVED])) {
                    throw new \RuntimeException('此狀態無法刪除。');
                }

                $sale->fees()->delete();
                $sale->items()->delete();
                $sale->delete();
            });

            $this->selectedSale = null;
            $this->drawer = false;
            $this->showSuccess('銷售單已刪除，相關庫存已回滾。');
        } catch (\Throwable $e) {
            $this->showErrorAlert('刪除銷售單失敗', $e->getMessage());
        }
    }

    // =========================================================================
    // SECTION: 🆕 結算相關方法
    // =========================================================================

    /**
     * 銷售結算（approved → settled）
     */
    public function settleSale(int $saleId)
    {
        try {
            $sale = Sale::findOrFail($saleId);

            if (!$sale->status->canSettle()) {
                throw new \RuntimeException(
                    "目前狀態為「{$sale->status->label()}」，無法結算。僅「已審核」或「待結算」狀態可結算。"
                );
            }

            if ($sale->hasReturnRecords()) {
                throw new \RuntimeException('此訂單已有退貨紀錄，無法結算。');
            }

            if (!$sale->stocked_out_at) {
                throw new \RuntimeException('訂單尚未出貨，無法結算。');
            }

            if (!$sale->needsSettlement()) {
                throw new \RuntimeException(
                    "付款方式為「{$sale->payment_method_name}」，不需要結算。"
                );
            }

            $sale->settle(
                actor: auth()->user(),
                data: [
                    'amount'         => $sale->customer_total,
                    'payment_method' => $sale->payment_method,
                    'settled_at'     => now(),
                    'fee'            => 0,
                ]
            );

            $this->selectedSale = $sale->fresh(['customer', 'items.product', 'user', 'shop', 'warehouse', 'fees']);
            $this->showSuccess("銷售單 {$sale->invoice_number} 已結算完成！");
        } catch (\Throwable $e) {
            $this->showErrorAlert('銷售結算失敗', $e->getMessage());
        }
    }

    // =========================================================================
    // SECTION: 🆕 計算屬性（供 Blade 判斷按鈕顯示）
    // =========================================================================

    public function getCanSettleProperty(): bool
    {
        if (!$this->selectedSale) {
            return false;
        }

        return $this->selectedSale->status->canSettle()
            && !$this->selectedSale->hasReturnRecords()
            && $this->selectedSale->stocked_out_at
			&& $this->selectedSale->needsSettlement();
    }

    public function getIsFinalizedProperty(): bool
    {
        if (!$this->selectedSale) {
            return true;
        }

        return $this->selectedSale->status->isFinalized()
            || $this->selectedSale->hasReturnRecords();
    }

    /**
     * GMROI 毛利效率分析：期間月數（1 / 3 / 6 / 12）
     */
    public int $gmroiMonths = 3;

    /**
     * GMROI 是否展開（避免頁面太長）
     */
    public bool $showGmroi = false;

    /**
     * 切換期間時，清除 computed 快取
     */
    public function updatedGmroiMonths(): void
    {
        unset($this->gmroiItems);
    }

    /**
     * GMROI 分析資料
     */
    #[Computed]
    public function gmroiItems(): Collection
    {
        $to   = now()->endOfMonth();
        $from = now()->subMonths($this->gmroiMonths - 1)->startOfMonth();

        return app(\App\Services\Analytics\SalesAnalyticsService::class)
            ->gmroiAnalysis($from, $to);
    }

    /**
     * GMROI 摘要統計（給摘要卡用）
     */
    #[Computed]
    public function gmroiSummary(): array
    {
        $items = $this->gmroiItems;

        if ($items->isEmpty()) {
            return [
                'totalRevenue'      => 0.0,
                'totalGrossProfit'  => 0.0,
                'totalInventoryCost'=> 0.0,
                'overallGmroi'      => 0.0,
                'highPerformers'    => 0,
                'lowPerformers'     => 0,
            ];
        }

        $totalRevenue       = $items->sum('revenue');
        $totalGrossProfit   = $items->sum('grossProfit');
        $totalInventoryCost = $items->sum('avgInventoryCost');

        return [
            'totalRevenue'       => $totalRevenue,
            'totalGrossProfit'   => $totalGrossProfit,
            'totalInventoryCost' => $totalInventoryCost,
            'overallGmroi'       => $totalInventoryCost > 0
                ? round($totalGrossProfit / $totalInventoryCost, 2)
                : 0.0,
            'highPerformers'     => $items->where('gmroi', '>=', 3)->count(),
            'lowPerformers'      => $items->where('gmroi', '<', 1)->count(),
        ];
    }
	
    // =========================================================================
    // SECTION: render()
    // =========================================================================

    public function render(SalesAnalyticsService $analytics)
{

    // 統計指標：全部來自 Service（與儀表板一致）    
    $metrics = $analytics->overview();

    // 銷售清單（維持原本邏輯）
    $sales = Sale::with(['customer', 'user', 'shop', 'channel', 'warehouse', 'fees'])
        ->when($this->search, function ($query) {
            $query->where('invoice_number', 'like', "%{$this->search}%")
                ->orWhereHas('customer', fn($q) => $q->where('name', 'like', "%{$this->search}%"));
        })
        ->orderBy('sold_at', 'desc')
        ->paginate(10);

    $headers = [
        ['key' => 'invoice_number', 'label' => '銷售單號', 'class' => 'font-mono'],
        ['key' => 'status', 'label' => '狀態', 'class' => 'w-32'],
        ['key' => 'shop.name', 'label' => '分店', 'class' => 'w-40'],
        ['key' => 'channel.name', 'label' => '銷售通路'],
        ['key' => 'customer.name', 'label' => '客戶'],
        ['key' => 'customer_total', 'label' => '買家實付', 'textAlign' => 'text-right'],
        ['key' => 'final_net_amount', 'label' => '最終進帳', 'textAlign' => 'text-right'],
        ['key' => 'sold_at', 'label' => '銷售日期', 'class' => 'w-32'],
    ];

    return view('livewire.sales.index', [
        'metrics' => $metrics,
        'sales' => $sales,
        'headers' => $headers,
        'canSettle' => $this->canSettle,
        'isFinalized' => $this->isFinalized,
    ]);
}
}