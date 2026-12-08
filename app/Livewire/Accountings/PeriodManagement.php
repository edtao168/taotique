<?php
// 檔案路徑：app/Livewire/Accountings/PeriodManagement.php

namespace App\Livewire\Accountings;

use App\Enums\WorkflowStatus;
use App\Models\AccountingPeriod;
use App\Models\Sale;
use App\Traits\WithAlert;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Component;

class PeriodManagement extends Component
{
    use WithAlert;

    // 近 12 個會計期間狀態列表
    public array $periods = [];

    // 欲關帳的目標年月（格式：Y-m）
    public string $yearMonth = '';

    // 關帳備註
    public ?string $note = null;

    /**
     * 初始化元件：載入近 12 個月期間並預設為上個月
     */
    public function mount(): void
    {
        $this->yearMonth = now()->subMonth()->format('Y-m');
        $this->loadPeriods();
    }

    /**
     * 載入近 12 個會計期間（由當月往回推 11 個月）
     */
    public function loadPeriods(): void
    {
        $this->periods = collect(range(0, 11))->map(function (int $i) {
            $month = now()->subMonths($i)->format('Y-m');
            $record = AccountingPeriod::where('period', $month)->first();

            return [
                'period'       => $month,
                'is_closed'    => $record && !is_null($record->closed_at),
                'closed_at'    => $record?->closed_at,
                'closed_by'    => $record?->closer?->name,
                'reopened_at'  => $record?->reopened_at,
                'reopened_by'  => $record?->reoper?->name,
                'reopen_count' => $record?->reopen_count ?? 0,
                'note'         => $record?->note,
            ];
        })->toArray();
    }

    /**
     * 執行會計期間關帳
     */
    public function close(): void
    {
        // 1. 基本欄位驗證
        $this->validate([
            'yearMonth' => 'required|date_format:Y-m',
            'note'      => 'nullable|string|max:255',
        ]);

        try {
            // 2. 期間日期合理性檢查（不可關閉未來月份，且不得超過上個月）
            $inputDate = Carbon::createFromFormat('Y-m', $this->yearMonth);
            if ($inputDate->isFuture()) {
                throw new \RuntimeException('不能關閉未來的會計期間。');
            }

            $lastMonth = Carbon::now()->subMonth()->format('Y-m');
            if ($this->yearMonth > $lastMonth) {
                throw new \RuntimeException('只能關閉上個月或更早的會計期間。');
            }

            $year = substr($this->yearMonth, 0, 4);
            $month = substr($this->yearMonth, 5, 2);

            // 3. 在交易與列鎖下完成單據檢核與關帳寫入
            DB::transaction(function () use ($year, $month) {
                // 鎖定同期間紀錄，避免多人同時關帳造成重複建立
                AccountingPeriod::where('period', $this->yearMonth)
                    ->lockForUpdate()
                    ->first();

                // 檢查該月份是否仍有未完成的銷售單
                $pendingSales = Sale::whereYear('sold_at', $year)
                    ->whereMonth('sold_at', $month)
                    ->whereNotIn('status', [
                        WorkflowStatus::COMPLETED->value,
                        WorkflowStatus::CANCELLED->value,
                        WorkflowStatus::SETTLED->value,
                    ])
                    ->count();

                if ($pendingSales > 0) {
                    throw new \RuntimeException("該月份尚有 {$pendingSales} 筆未完成的銷售單，請先處理。");
                }

                // 檢查該月份是否仍有未結算的非現金銷售單
                $unsettledSales = Sale::whereYear('sold_at', $year)
                    ->whereMonth('sold_at', $month)
                    ->needsSettlement()
                    ->count();

                if ($unsettledSales > 0) {
                    throw new \RuntimeException("該月份尚有 {$unsettledSales} 筆未結算的訂單，請先結算。");
                }

                AccountingPeriod::close($this->yearMonth, $this->note);
            }, 3);

            $this->loadPeriods();
            $this->reset(['note']);
            $this->showSuccess("{$this->yearMonth} 已關帳完成！");
        } catch (\Throwable $e) {
            Log::warning('Accounting period close failed', [
                'period' => $this->yearMonth,
                'error'  => $e->getMessage(),
            ]);
            $this->showErrorAlert('關帳失敗', $e->getMessage());
        }
    }

    /**
     * 執行會計期間反關帳（僅限管理員）
     */
    public function reopen(string $period): void
    {
        try {
            // 僅允許管理員執行反關帳
            if (!auth()->user()?->hasRole('admin')) {
                throw new \RuntimeException('只有管理員可以執行反關帳。');
            }

            DB::transaction(function () use ($period) {
                AccountingPeriod::where('period', $period)
                    ->lockForUpdate()
                    ->first();

                AccountingPeriod::reopen($period);
            }, 3);

            $this->loadPeriods();
            $this->showSuccess("{$period} 已重新開啟。");
        } catch (\Throwable $e) {
            Log::warning('Accounting period reopen failed', [
                'period' => $period,
                'error'  => $e->getMessage(),
            ]);
            $this->showErrorAlert('反關帳失敗', $e->getMessage());
        }
    }

    /**
     * 渲染會計期間管理視圖
     */
    public function render()
    {
        return view('livewire.accountings.period-management');
    }
}