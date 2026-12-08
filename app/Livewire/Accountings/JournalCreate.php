<?php

namespace App\Livewire\Accountings;

use App\Models\Account;
use App\Models\AccountingRule;
use App\Models\Journal;
use App\Models\JournalItem;
use App\Traits\HasAccountSearch;
use App\Traits\WithAlert;
use App\Enums\WorkflowStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Component;

class JournalCreate extends Component
{
    use HasAccountSearch, WithAlert;

    public ?int $journalId = null;
    public bool $isEdit = false;

    // 傳票主檔欄位
    public string $entry_date = '';
    public string $description = '';
    
    // 多科目分錄陣列
    public array $entries = [];
    public array $availableAccounts = [];

    // ==============================================
    // 生命週期
    // ==============================================
    public function mount(Journal $journal = null): void
    {
		if ($journal && $journal->exists) {
            // 不可編輯的傳票（例如已過帳或已結案）不得進入編輯模式
            if (!$journal->isEditable()) {
                $this->showErrorAlert('無法修改傳票', '該傳票已過帳或結案，不可進行修改。');
                $this->redirect(route('accountings.journals.index'), navigate: true);
                return;
            }

            $this->isEdit = true;
            $this->journalId = $journal->id;
            $this->entry_date = $journal->entry_date->format('Y-m-d');
            $this->description = $journal->description;

            $items = $journal->items()->with('account')->get();
            $this->entries = [];
            foreach ($items as $item) {
				$isDebit = bccomp((string) ($item->debit ?? '0'), '0', 4) > 0;
                $this->entries[] = [
                    'account_id'   => $item->account_id,
                    'account_code' => $item->account->code ?? '',
                    'account_name' => $item->account->name ?? '',
                    'entry_type'   => $isDebit ? 'debit' : 'credit',
                    'amount'       => $isDebit ? (string) $item->debit : (string) $item->credit,
                ];
            }
			
			// 若草稿尚無明細，預設補齊借貸各一行
            if (empty($this->entries)) {
                $this->entries = [
                    ['account_id' => null, 'account_code' => '', 'account_name' => '', 'entry_type' => 'debit', 'amount' => '0'],
                    ['account_id' => null, 'account_code' => '', 'account_name' => '', 'entry_type' => 'credit', 'amount' => '0'],
                ];
            }
        } else {
            $this->isEdit = false;
            $this->entry_date = now()->format('Y-m-d');
            
            $this->entries = [
                ['account_id' => null, 'account_code' => '', 'account_name' => '', 'entry_type' => 'debit', 'amount' => '0'],
                ['account_id' => null, 'account_code' => '', 'account_name' => '', 'entry_type' => 'credit', 'amount' => '0'],
            ];
        }

        $this->loadAvailableAccounts();
        $this->search('');
    }

    /**
     * 載入所有可用科目（長度為6碼且啟用中）
     */
    protected function loadAvailableAccounts(): void
    {
        $this->availableAccounts = Account::where('is_active', true)
            ->whereRaw('LENGTH(code) = 6')
            ->orderBy('code')
            ->get()
            ->map(fn($a) => [
                'id' => (string)$a->code,
                'code' => $a->code,
                'name' => "【{$a->code}】{$a->name}",
                'account_id' => $a->id,
            ])
            ->toArray();
    }

    /**
     * 載入業務類型選項
     */
    protected function loadEventTypes(): void
    {
        $this->eventTypeOptions = AccountingRule::where('is_active', true)
            ->get()
            ->map(fn($rule) => [
                'id' => $rule->event_type,
                'name' => $this->getEventTypeLabel($rule->event_type),
            ])
            ->toArray();
    }

    protected function getEventTypeLabel(string $eventType): string
    {
        return match($eventType) {
            'retail_sale' => '實體店銷售',
            'online_sale' => '線上銷售',
            'expense' => '費用支出',
            'purchase' => '採購進貨',
            default => $eventType,
        };
    }

    /**
     * 載入既有草稿資料（編輯模式）
     */
    protected function loadJournalData(Journal $journal): void
    {
        $journal->load('items.account');
        $this->entry_date = $journal->entry_date->format('Y-m-d');
        $this->description = $journal->description;
        $this->event_type = $journal->reference_type === 'manual' ? '' : $journal->reference_type;
        
        // 將既有分錄項目轉換為 entries 陣列
        $this->entries = [];
        foreach ($journal->items as $item) {
            $isDebit = bccomp($item->debit, '0', 4) > 0;
            $this->entries[] = [
                'account_code' => $item->account->code,
                'account_name' => $item->account->name,
                'entry_type' => $isDebit ? 'debit' : 'credit',
                'amount' => $isDebit ? $item->debit : $item->credit,
                'account_id' => $item->account_id,
            ];
        }
        
        // 如果沒有項目，維持預設兩行
        if (empty($this->entries)) {
            $this->entries = [
                ['account_code' => '', 'account_name' => '', 'entry_type' => 'debit', 'amount' => '0', 'account_id' => null],
                ['account_code' => '', 'account_name' => '', 'entry_type' => 'credit', 'amount' => '0', 'account_id' => null],
            ];
        }
    }

    // ==============================================
    // 動態增刪分錄行（參考 JournalCorrect）
    // ==============================================

    public function addEntry(): void
    {
        $this->entries[] = [
            'account_code' => '',
            'account_name' => '',
            'entry_type' => 'debit',
            'amount' => '0',
            'account_id' => null,
        ];
		$this->search('');
    }

    public function removeEntry(int $index): void
    {
        if (count($this->entries) <= 2) {
            $this->showWarningAlert('至少保留兩行', '至少需要保留兩個科目（借貸雙方）。');
            return;
        }
        unset($this->entries[$index]);
        $this->entries = array_values($this->entries);
    }

    public function updateEntryAccount(int $index, string $accountCode): void
    {
        if (!isset($this->entries[$index])) {
            return;
        }
		
		$account = Account::where('code', $accountCode)->first();
        if ($account) {
            $this->entries[$index]['account_code'] = $accountCode;
            $this->entries[$index]['account_name'] = $account->name;
            $this->entries[$index]['account_id'] = $account->id;
        }
    }

    public function updateEntryType(int $index, string $type): void
    {
		if (!isset($this->entries[$index])) {
            return;
        }
		
        $this->entries[$index]['entry_type'] = $type;
    }

    // ==============================================
    // 借貸平衡驗證
    // ==============================================
    protected function getTotals(): array
    {
        $totalDebit = '0';
        $totalCredit = '0';
        
		foreach ($this->entries as $entry) {
            $amount = (string) ($entry['amount'] ?? '0');
            if (bccomp($amount, '0', 4) <= 0) {
                continue;
            }

            if (($entry['entry_type'] ?? 'debit') === 'debit') {
                $totalDebit = bcadd($totalDebit, $amount, 4);
            } else {
                $totalCredit = bcadd($totalCredit, $amount, 4);
            }
        }
        
        return [$totalDebit, $totalCredit];
    }
    
    protected function isBalanced(): bool
    {
        [$totalDebit, $totalCredit] = $this->getTotals();
        return bccomp($totalDebit, $totalCredit, 4) === 0;
    }

    // ==============================================
    // 存檔
    // ==============================================
    public function save(): void
    {
        $this->validate([
            'entry_date'  => 'required|date',
            'description' => 'required|max:500',
        ]);

        $hasValidEntry = false;
        foreach ($this->entries as $index => $entry) {
            if (empty($entry['account_code'])) {
                $this->showErrorAlert('科目未選擇', '第 ' . ($index + 1) . ' 行請選擇會計科目。');
                return;
            }

            $amount = (string) ($entry['amount'] ?? '0');
            if (bccomp($amount, '0', 4) <= 0) {
                continue;
            }

            if (empty($entry['account_id'])) {
                $account = Account::where('code', $entry['account_code'])->first();
                if (!$account) {
                    $this->showErrorAlert('科目無效', '第 ' . ($index + 1) . ' 行的會計科目不存在。');
                    return;
                }
                $this->entries[$index]['account_id'] = $account->id;
            }

            $hasValidEntry = true;
        }

        if (!$hasValidEntry) {
            $this->showErrorAlert('金額不足', '請至少輸入一筆金額大於 0 的分錄。');
            return;
        }

        if (!$this->isBalanced()) {
            [$totalDebit, $totalCredit] = $this->getTotals();
            $this->showErrorAlert('借貸不平衡', "借方 {$totalDebit} ≠ 貸方 {$totalCredit}");
            return;
        }

        $shopId = (int) (auth()->user()?->current_shop_id ?? auth()->user()?->shop_id ?? 1);

        try {
            DB::transaction(function () use ($shopId) {
                if ($this->isEdit) {
                    $journal = Journal::lockForUpdate()->findOrFail($this->journalId);

                    if ($journal->status !== WorkflowStatus::DRAFT) {
                        throw new \RuntimeException('此傳票已非草稿狀態，無法更新。');
                    }

                    $journal->update([
                        'entry_date'  => $this->entry_date,
                        'description' => $this->description,
                    ]);
                    $journal->items()->delete();
                } else {
                    $journal = Journal::create([
                        'shop_id'       => $shopId,
                        'currency'      => 'TWD',
                        'exchange_rate' => '1.0000',
                        'entry_date'    => $this->entry_date,
                        'description'   => $this->description,
                        'status'        => WorkflowStatus::DRAFT,
                    ]);
                }

                foreach ($this->entries as $entry) {
                    $amt = (string) ($entry['amount'] ?? '0');
                    if (bccomp($amt, '0', 4) <= 0) {
                        continue;
                    }

                    JournalItem::create([
                        'shop_id'       => $shopId,
                        'journal_id'    => $journal->id,
                        'account_id'    => $entry['account_id'],
                        'debit'         => ($entry['entry_type'] ?? 'debit') === 'debit' ? $amt : '0.0000',
                        'credit'        => ($entry['entry_type'] ?? 'debit') === 'credit' ? $amt : '0.0000',
                        'currency'      => 'TWD',
                        'exchange_rate' => '1.0000',
                    ]);
                }
            }, 3);

            $this->showSuccess('傳票已儲存');
            $this->redirect(route('accountings.journals.index'), navigate: true);
        } catch (\Throwable $e) {
            Log::error('Journal save error', ['msg' => $e->getMessage()]);
            $this->showErrorAlert('儲存傳票失敗', $e->getMessage());
        }
    }

    /**
     * 刪除草稿
     */
    public function deleteDraft(): void
    {
        if (!$this->isEdit || !$this->journalId) return;
        
		try {
            DB::transaction(function () {
                $journal = Journal::lockForUpdate()->findOrFail($this->journalId);
                if ($journal->status !== WorkflowStatus::DRAFT) {
                    throw new \RuntimeException('僅草稿狀態傳票可刪除。');
                }
                $journal->items()->delete();
                $journal->delete();
            }, 3);

            $this->showSuccess('已刪除草稿傳票');
            $this->redirect(route('accountings.journals.index'), navigate: true);
        } catch (\Throwable $e) {
            $this->showErrorAlert('刪除草稿失敗', $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.accountings.journal-create');
    }
}