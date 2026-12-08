<?php
// 檔案路徑：app/Livewire/Accountings/JournalIndex.php

namespace App\Livewire\Accountings;

use App\Enums\WorkflowStatus;
use App\Models\Journal;
use App\Traits\WithAlert;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class JournalIndex extends Component
{
    use WithPagination, WithAlert;

    public string $search = '';
    public string $status = '';
    public array $date_range = [];

    public ?int $selectedJournalId = null;
    public ?Journal $selectedJournal = null;

    public bool $showDrawer = false;
    public bool $showRejectModal = false;
    public string $rejectReason = '';

    protected $paginationTheme = 'bootstrap';

    /**
     * 搜尋條件異動時重設分頁
     */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * 狀態篩選異動時重設分頁
     */
    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    /**
     * 開啟傳票詳情抽屜並載入明細與店鋪資訊
     */
    public function openDrawer(int $journalId): void
    {
        $journal = Journal::with(['items.account', 'shop'])->find($journalId);
        if (!$journal) {
            $this->showErrorAlert('查詢失敗', '找不到該傳票紀錄，可能已被移除。');
            return;
        }

        $this->selectedJournalId = $journal->id;
        $this->selectedJournal = $journal;
        $this->showDrawer = true;
    }

    /**
     * 關閉傳票詳情抽屜並重設駁回表單狀態
     */
    public function closeDrawer(): void
    {
        $this->selectedJournalId = null;
        $this->selectedJournal = null;
        $this->showDrawer = false;
        $this->reset('showRejectModal', 'rejectReason');
    }

    /**
     * 將草稿傳票送出／完成過帳
     */
    public function submitForApproval(int $journalId): void
    {
        try {
            DB::transaction(function () use ($journalId) {
                $journal = Journal::lockForUpdate()->findOrFail($journalId);

                // 防呆：僅草稿狀態可送出過帳
                if ($journal->status !== WorkflowStatus::DRAFT) {
                    throw new \RuntimeException('僅草稿狀態傳票可執行送出過帳。');
                }

                $journal->update([
                    'status' => WorkflowStatus::POSTED,
                ]);
            }, 3);

            $this->showSuccess('傳票已完成送出過帳');
            $this->refreshSelected();
        } catch (\Throwable $e) {
            $this->showErrorAlert('送出過帳失敗', $e->getMessage());
        }
    }

    /**
     * 審核通過並結案傳票
     */
    public function approve(int $journalId): void
    {
        try {
            DB::transaction(function () use ($journalId) {
                $journal = Journal::lockForUpdate()->findOrFail($journalId);

                // 防呆：僅已過帳或草稿狀態可執行審核結案
                if (!in_array($journal->status, [WorkflowStatus::POSTED, WorkflowStatus::DRAFT], true)) {
                    throw new \RuntimeException('僅已過帳或草稿狀態傳票可執行審核。');
                }

                $journal->update([
                    'status'      => WorkflowStatus::CLOSED,
                    'approved_by' => auth()->user()?->name ?? 'Admin',
                    'approved_at' => now(),
                ]);
            }, 3);

            $this->showSuccess('憑證審核通過並已結案');
            $this->refreshSelected();
        } catch (\Throwable $e) {
            $this->showErrorAlert('審核失敗', $e->getMessage());
        }
    }

    /**
     * 駁回已過帳傳票退回草稿狀態
     */
    public function rejectApproval(int $journalId): void
    {
        $this->validate([
            'rejectReason' => 'required|max:200',
        ]);

        try {
            DB::transaction(function () use ($journalId) {
                $journal = Journal::lockForUpdate()->findOrFail($journalId);

                // 防呆：僅已過帳狀態可駁回
                if ($journal->status !== WorkflowStatus::POSTED) {
                    throw new \RuntimeException('僅已過帳狀態傳票可執行駁回。');
                }

                $journal->update([
                    'status'        => WorkflowStatus::DRAFT,
                    'rejected_by'   => auth()->user()?->name ?? 'Admin',
                    'rejected_at'   => now(),
                    'reject_reason' => $this->rejectReason,
                ]);
            }, 3);

            $this->showInfo('已將傳票駁回為草稿狀態');
            $this->showRejectModal = false;
            $this->reset('rejectReason');
            $this->refreshSelected();
        } catch (\Throwable $e) {
            $this->showErrorAlert('駁回失敗', $e->getMessage());
        }
    }

    /**
     * 刪除草稿傳票與其分錄明細
     */
    public function delete(int $journalId): void
    {
        try {
            DB::transaction(function () use ($journalId) {
                $journal = Journal::lockForUpdate()->findOrFail($journalId);

                // 防呆：僅草稿狀態可刪除
                if ($journal->status !== WorkflowStatus::DRAFT) {
                    throw new \RuntimeException('僅草稿狀態傳票可刪除。');
                }

                $journal->items()->delete();
                $journal->delete();
            }, 3);

            $this->showSuccess('已刪除草稿傳票');
            $this->closeDrawer();
        } catch (\Throwable $e) {
            $this->showErrorAlert('刪除失敗', $e->getMessage());
        }
    }

    /**
     * 重新載入目前抽屜選取的傳票最新資料
     */
    protected function refreshSelected(): void
    {
        if ($this->selectedJournalId) {
            $this->selectedJournal = Journal::with(['items.account', 'shop'])
                ->findOrFail($this->selectedJournalId);
        }
    }

    /**
     * 渲染日記帳列表頁面
     */
    public function render()
    {
        $query = Journal::query()
            ->with(['items.account', 'shop'])
            ->when($this->search, fn($q) => $q->where('description', 'like', "%{$this->search}%"))
            ->when($this->status, fn($q) => $q->where('status', $this->status))
            ->orderBy('entry_date', 'desc')
            ->orderBy('id', 'desc');

        return view('livewire.accountings.journal-index', [
            'journals' => $query->paginate(15),
        ]);
    }
}