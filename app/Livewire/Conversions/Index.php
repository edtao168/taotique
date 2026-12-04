<?php
// 檔案路徑：app/Livewire/Conversions/Index.php

namespace App\Livewire\Conversions;

use App\Models\Conversion;
use App\Traits\WithAlert;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination, WithAlert;

    public string $search = '';
    public array $sortBy = ['column' => 'process_date', 'direction' => 'desc'];

    public bool $showDrawer = false;
    public ?Conversion $selectedConversion = null;

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function showDetails(int $id)
    {
        $this->selectedConversion = Conversion::with([
            'items.product',
            'items.warehouse',
            'user',
            'warehouse',
            'shop',
        ])->find($id);

        if (!$this->selectedConversion) {
            $this->showErrorAlert('查詢失敗', '找不到該拆裝單據，可能已被移除。');
            return;
        }

        $this->showDrawer = true;
    }

    /**
     * 執行拆裝入出庫與自動過帳（合併為單一操作）
     */
    public function submitConversionPost($id)
    {
        try {
            DB::transaction(function () use ($id) {
                $conversion = Conversion::where('id', $id)->lockForUpdate()->firstOrFail();

                if ($conversion->isFinalized()) {
                    throw new \RuntimeException('已結案或已取消的單據不可執行自動過帳。');
                }

                $conversion->post();
            });

            $this->showDrawer = false;
            $this->selectedConversion = null;
            $this->resetPage();
            $this->showSuccess('拆裝過帳與自動過帳已完成！');
        } catch (\Throwable $e) {
            $this->showErrorAlert('拆裝自動過帳失敗', $e->getMessage());
        }
    }

    public function delete(int $id)
    {
        try {
            DB::transaction(function () use ($id) {
                $conversion = Conversion::where('id', $id)->lockForUpdate()->firstOrFail();

                if ($conversion->isFinalized()) {
                    throw new \RuntimeException('已結案或已取消的單據不可刪除。');
                }

                $conversion->delete();
            });

            $this->showDrawer = false;
            $this->selectedConversion = null;
            $this->resetPage();
            $this->showSuccess('拆裝紀錄已刪除。');
        } catch (\Throwable $e) {
            $this->showErrorAlert('刪除拆裝紀錄失敗', $e->getMessage());
        }
    }

    public function render()
    {
        $headers = [
            ['key' => 'conversion_no', 'label' => '拆裝單號', 'class' => 'font-mono'],
            ['key' => 'process_date', 'label' => '作業日期', 'class' => 'w-32'],
            ['key' => 'user.name', 'label' => '操作員'],
            ['key' => 'items_count', 'label' => '品項數', 'class' => 'text-center'],
            ['key' => 'status', 'label' => '狀態', 'class' => 'text-center'],
            ['key' => 'remark', 'label' => '備註', 'sortable' => false],
        ];

        $conversions = Conversion::query()
            ->with(['user', 'warehouse', 'items'])
            ->when($this->search, function ($query) {
                $query->where('conversion_no', 'like', "%{$this->search}%")
                    ->orWhere('remark', 'like', "%{$this->search}%")
                    ->orWhereHas('warehouse', function ($q) {
                        $q->where('name', 'like', "%{$this->search}%");
                    });
            })
            ->orderBy($this->sortBy['column'], $this->sortBy['direction'])
            ->paginate(15);

        return view('livewire.conversions.index', [
            'conversions' => $conversions,
            'headers'     => $headers,
        ]);
    }
}