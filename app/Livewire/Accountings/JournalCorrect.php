<?php
// app/Livewire/Accountings/JournalCorrect.php

namespace App\Livewire\Accountings;

use App\Enums\JournalStatus;
use App\Models\Account;
use App\Models\Journal;
use App\Models\JournalItem;
use App\Traits\HasAccountSearch;
use App\Traits\WithAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Component;

class JournalCorrect extends Component
{
    use HasAccountSearch, WithAlert;

    public Journal $originalJournal;
    public ?int $originalJournalId = null;
    public ?string $event_type = null;

    // 更正憑證表單欄位
    public string $entry_date = '';
    public string $description = '';
    public string $correction_reason = '';

    // 多科目更正資料結構
    public array $originalItems = [];
    public array $correctedItems = [];
    public array $availableAccounts = [];

    // 預覽與 UI 狀態
    public array $diff_lines = [];
    public array $generated_lines = [];
    public array $paymentOptions = [];
    public string $correction_summary = '';
    public bool $showOriginalDrawer = false;

    public function mount(Journal $journal): void
    {
        $this->originalJournal = $journal;
        $this->originalJournalId = $journal->id;

        // 防呆：僅已過帳分錄可執行更正
        if ($journal->status !== JournalStatus::POSTED) {
            $this->showErrorAlert('無法更正分錄', '僅已過帳分錄可進行更正。');
            $this->redirect(route('accountings.journals.index'), navigate: true);
            return;
        }

        // 防呆：不可對更正分錄再次更正
        if ($journal->reference_type === 'correct') {
            $this->showErrorAlert('無法更正分錄', '不可對更正分錄再次執行更正。');
            $this->redirect(route('accountings.journals.index'), navigate: true);
            return;
        }

        // 防呆：同一張原始分錄不可重複建立更正分錄
        $exists = Journal::where('corrects_journal_id', $this->originalJournalId)->exists();
        if ($exists) {
            $this->showErrorAlert('已存在更正紀錄', '此分錄已經存在更正紀錄，請勿重複操作。');
            $this->redirect(route('accountings.journals.index'), navigate: true);
            return;
        }

        $this->loadOriginalData();
        $this->loadAvailableAccounts();
        $this->loadPaymentOptions();
        $this->search('');
        $this->generateDiffEntries();
    }

    protected function loadOriginalData(): void
    {
        $this->originalJournal->load('items.account');
        $this->event_type = $this->originalJournal->reference_type;
        $this->entry_date = now()->format('Y-m-d');
        $this->description = '[更正] ' . $this->originalJournal->description;

        $this->originalItems = [];
        $this->correctedItems = [];

        // 原始分錄無明細時，提供借貸各一行空白更正項目
        if ($this->originalJournal->items->isEmpty()) {
            $this->showWarningAlert('原始憑證無分錄項目', '原始憑證無分錄項目，請直接新增更正分錄。');

            $this->correctedItems = [
                [
                    'id'              => null,
                    'account_id'      => null,
                    'account_code'    => '',
                    'account_name'    => '',
                    'entry_type'      => 'debit',
                    'amount'          => '0',
                    'original_amount' => '0',
                ],
                [
                    'id'              => null,
                    'account_id'      => null,
                    'account_code'    => '',
                    'account_name'    => '',
                    'entry_type'      => 'credit',
                    'amount'          => '0',
                    'original_amount' => '0',
                ],
            ];
            return;
        }

        foreach ($this->originalJournal->items as $item) {
            $isDebit = bccomp((string) ($item->debit ?? '0'), '0', 4) > 0;
            $amount = $isDebit ? (string) $item->debit : (string) $item->credit;

            $this->originalItems[] = [
                'id'              => $item->id,
                'account_id'      => $item->account_id,
                'account_code'    => $item->account->code ?? '',
                'account_name'    => $item->account->name ?? '',
                'entry_type'      => $isDebit ? 'debit' : 'credit',
                'amount'          => $amount,
                'original_amount' => $amount,
            ];

            $this->correctedItems[] = [
                'id'              => $item->id,
                'account_id'      => $item->account_id,
                'account_code'    => $item->account->code ?? '',
                'account_name'    => '【' . ($item->account->code ?? '') . '】' . ($item->account->name ?? ''),
                'entry_type'      => $isDebit ? 'debit' : 'credit',
                'amount'          => $amount,
                'original_amount' => $amount,
            ];
        }
    }

    protected function loadAvailableAccounts(): void
    {
        $accounts = Account::where('is_active', true)
            ->whereRaw('LENGTH(code) <= 6')
            ->orderBy('code')
            ->get();

        $this->availableAccounts = $accounts->map(fn($account) => [
            'id'          => $account->id,
            'code'        => $account->code,
            'name'        => '【' . $account->code . '】' . $account->name,
            'type'        => $account->type,
            'normal_side' => $account->normal_side,
        ])->toArray();
    }

    protected function loadPaymentOptions(): void
    {
        $paymentAccounts = Account::where('is_active', true)
            ->where('type', 'asset')
            ->where(function ($q) {
                $q->where('code', 'like', '1001%')
                    ->orWhere('code', 'like', '1002%')
                    ->orWhere('code', 'like', '1012%');
            })
            ->whereRaw('LENGTH(code) = 6')
            ->orderBy('code')
            ->get();

        $this->paymentOptions = $paymentAccounts->map(fn($account) => [
            'id'   => $account->id,
            'code' => $account->code,
            'name' => '【' . $account->code . '】' . $account->name,
        ])->toArray();
    }

    public function updatedCorrectedItems($value, $key)
    {
        if (str_contains($key, '.')) {
            [$index, $field] = explode('.', $key);
            if ($field === 'account_code') {
                $this->updateItemAccount((int) $index, (string) $value);
            } else {
                $this->generateDiffEntries();
            }
        }
    }

    public function updateItemAmount($index, $amount)
    {
        if (!isset($this->correctedItems[(int) $index])) {
            return;
        }
        $this->correctedItems[(int) $index]['amount'] = $amount;
        $this->generateDiffEntries();
    }

    public function updateItemAccount($index, $accountCode)
    {
        $idx = (int) $index;
        if (!isset($this->correctedItems[$idx])) {
            return;
        }

        $account = collect($this->availableAccounts)->firstWhere('code', $accountCode);
        if ($account) {
            $this->correctedItems[$idx]['account_code'] = $accountCode;
            $this->correctedItems[$idx]['account_id'] = $account['id'];
            $this->correctedItems[$idx]['account_name'] = $account['name'];
            $this->correctedItems[$idx]['entry_type'] = $account['normal_side'] ?? 'debit';
        }
        $this->generateDiffEntries();
    }

    public function addItem()
    {
        $this->correctedItems[] = [
            'id'              => null,
            'account_id'      => null,
            'account_code'    => '',
            'account_name'    => '',
            'entry_type'      => 'debit',
            'amount'          => '0',
            'original_amount' => '0',
        ];
        $this->search('');
        $this->generateDiffEntries();
    }

    public function removeItem($index)
    {
        if (count($this->correctedItems) <= 2) {
            $this->showWarningAlert('至少保留兩行', '至少需要保留兩個科目（借貸雙方）。');
            return;
        }

        unset($this->correctedItems[$index]);
        $this->correctedItems = array_values($this->correctedItems);
        $this->generateDiffEntries();
    }

    protected function calculateTotals(): array
    {
        $totalDebit = '0';
        $totalCredit = '0';

        foreach ($this->correctedItems as $item) {
            $amount = (string) ($item['amount'] ?? '0');
            if (($item['entry_type'] ?? 'debit') === 'debit') {
                $totalDebit = bcadd($totalDebit, $amount, 4);
            } else {
                $totalCredit = bcadd($totalCredit, $amount, 4);
            }
        }

        return [$totalDebit, $totalCredit];
    }

    /**
     * 依科目代碼彙總原始借貸淨額（借方為正，貸方為負）
     */
    protected function buildOriginalNetByAccount(): array
    {
        $netByCode = [];
        $metaByCode = [];

        foreach ($this->originalItems as $orig) {
            $code = $orig['account_code'];
            if ($code === '') {
                continue;
            }

            $signed = ($orig['entry_type'] ?? 'debit') === 'debit'
                ? (string) ($orig['amount'] ?? '0')
                : bcsub('0', (string) ($orig['amount'] ?? '0'), 4);

            $netByCode[$code] = bcadd($netByCode[$code] ?? '0', $signed, 4);
            $metaByCode[$code] = [
                'account_id'   => $orig['account_id'],
                'account_code' => $code,
                'account_name' => $orig['account_name'],
            ];
        }

        return [$netByCode, $metaByCode];
    }

    protected function generateDiffEntries(): void
    {
        $this->diff_lines = [];
        $this->generated_lines = [];

        // 原始分錄為空時，直接將非零更正項目轉為新增分錄
        if (empty($this->originalItems)) {
            foreach ($this->correctedItems as $item) {
                $amt = (string) ($item['amount'] ?? '0');
                if (empty($item['account_code']) || bccomp($amt, '0', 4) === 0) {
                    continue;
                }

                $cleanName = str_replace(['【', '】'], '', explode('】', (string) ($item['account_name'] ?? ''))[1] ?? ($item['account_name'] ?? ''));

                $this->diff_lines[] = [
                    'account_id'   => $item['account_id'],
                    'account_code' => $item['account_code'],
                    'account_name' => $cleanName,
                    'entry_type'   => $item['entry_type'] ?? 'debit',
                    'amount'       => $amt,
                    'action'       => 'confirm',
                    'action_label' => '新增科目分錄',
                    'color'        => 'success',
                    'icon'         => 'o-check-circle',
                ];
            }

            $this->correction_summary = !empty($this->diff_lines)
                ? '原始憑證無分錄，將新增更正分錄。'
                : '請至少新增一筆借方與貸方科目';
            return;
        }

        [$originalNetByCode, $originalMetaByCode] = $this->buildOriginalNetByAccount();

        $correctedNetByCode = [];
        $correctedMetaByCode = [];
        foreach ($this->correctedItems as $item) {
            $code = $item['account_code'] ?? '';
            if ($code === '') {
                continue;
            }

            $amt = (string) ($item['amount'] ?? '0');
            $signed = ($item['entry_type'] ?? 'debit') === 'debit'
                ? $amt
                : bcsub('0', $amt, 4);

            $correctedNetByCode[$code] = bcadd($correctedNetByCode[$code] ?? '0', $signed, 4);
            $correctedMetaByCode[$code] = $item;
        }

        $allCodes = array_unique(array_merge(array_keys($originalNetByCode), array_keys($correctedNetByCode)));
        $correctionParts = [];

        foreach ($allCodes as $code) {
            $oldSigned = $originalNetByCode[$code] ?? '0';
            $newSigned = $correctedNetByCode[$code] ?? '0';
            $diffSigned = bcsub($newSigned, $oldSigned, 4);

            if (bccomp($diffSigned, '0', 4) === 0) {
                continue;
            }

            $meta = $correctedMetaByCode[$code] ?? $originalMetaByCode[$code];
            $displayName = $meta['account_name'] ?? $code;
            $cleanName = str_replace(['【', '】'], '', explode('】', (string) $displayName)[1] ?? (string) $displayName);

            if (bccomp($diffSigned, '0', 4) > 0) {
                $correctionParts[] = "{$displayName} 借方淨變動 {$diffSigned}";
                $this->diff_lines[] = [
                    'account_id'   => $meta['account_id'],
                    'account_code' => $code,
                    'account_name' => $cleanName,
                    'entry_type'   => 'debit',
                    'amount'       => $diffSigned,
                    'action'       => 'confirm',
                    'action_label' => '更正借方差額',
                    'color'        => 'success',
                    'icon'         => 'o-check-circle',
                ];
            } else {
                $absDiff = bcsub('0', $diffSigned, 4);
                $correctionParts[] = "{$displayName} 貸方淨變動 {$absDiff}";
                $this->diff_lines[] = [
                    'account_id'   => $meta['account_id'],
                    'account_code' => $code,
                    'account_name' => $cleanName,
                    'entry_type'   => 'credit',
                    'amount'       => $absDiff,
                    'action'       => 'cancel',
                    'action_label' => '更正貸方差額',
                    'color'        => 'error',
                    'icon'         => 'o-x-circle',
                ];
            }
        }

        // 驗證更正差額借貸是否平衡
        $diffDebit = '0';
        $diffCredit = '0';
        foreach ($this->diff_lines as $line) {
            if ($line['entry_type'] === 'debit') {
                $diffDebit = bcadd($diffDebit, (string) $line['amount'], 4);
            } else {
                $diffCredit = bcadd($diffCredit, (string) $line['amount'], 4);
            }
        }

        if (bccomp($diffDebit, $diffCredit, 4) !== 0) {
            $this->diff_lines = [];
            $this->correction_summary = '更正後差額借貸不平衡，請確認各科目金額與借貸方向。';
            return;
        }

        $this->correction_summary = !empty($correctionParts)
            ? '更正內容摘要：' . implode('、', $correctionParts) . '。'
            : '分錄內容無任何變動';

        $this->generateFullPreview();
    }

    protected function generateFullPreview(): void
    {
        $this->generated_lines = [];

        foreach ($this->originalItems as $item) {
            $this->generated_lines[] = [
                'account_code' => $item['account_code'],
                'account_name' => $item['account_name'],
                'entry_type'   => $item['entry_type'],
                'amount'       => $item['amount'],
                'is_original'  => true,
            ];
        }

        foreach ($this->diff_lines as $line) {
            $this->generated_lines[] = array_merge($line, ['is_original' => false]);
        }
    }

    public function save(): void
    {
        $exists = Journal::where('corrects_journal_id', $this->originalJournalId)->exists();
        if ($exists) {
            $this->showErrorAlert('已存在更正紀錄', '此分錄已經存在更正紀錄，無法重複儲存。');
            return;
        }

        $this->validate([
            'entry_date'        => 'required|date',
            'correction_reason' => 'required|string|min:5|max:500',
        ]);

        foreach ($this->correctedItems as $index => $item) {
            if (empty($item['account_code'])) {
                $this->showErrorAlert('科目未選擇', '第 ' . ($index + 1) . ' 行未選擇有效會計科目。');
                return;
            }
            if (bccomp((string) ($item['amount'] ?? '0'), '0', 4) === 0) {
                $this->showErrorAlert('金額無效', '第 ' . ($index + 1) . ' 行的金額不能為 0。');
                return;
            }
        }

        [$totalDebit, $totalCredit] = $this->calculateTotals();
        if (bccomp($totalDebit, $totalCredit, 4) !== 0) {
            $this->showErrorAlert('借貸不平衡', '更正後總體借貸不平衡：借方 = ' . $totalDebit . '，貸方 = ' . $totalCredit);
            return;
        }

        if (empty($this->diff_lines)) {
            $this->showErrorAlert('無更正差額', '無任何變更，無需產生更正憑證。');
            return;
        }

        try {
            DB::transaction(function () {
                $original = Journal::lockForUpdate()->findOrFail($this->originalJournalId);

                if ($original->status !== JournalStatus::POSTED) {
                    throw new \RuntimeException('原始分錄狀態已變更，非已過帳狀態。');
                }

                $shopId = (int) ($original->shop_id
                    ?? auth()->user()?->current_shop_id
                    ?? auth()->user()?->shop_id
                    ?? 1);

                $correction = Journal::create([
                    'shop_id'             => $shopId,
                    'currency'            => $original->currency,
                    'exchange_rate'       => $original->exchange_rate,
                    'entry_date'          => $this->entry_date,
                    'description'         => $this->description,
                    'reference_type'      => 'correct',
                    'corrects_journal_id' => $original->id,
                    'correction_reason'   => $this->correction_reason,
                    'status'              => JournalStatus::POSTED,
                    'created_by'          => auth()->id(),
                ]);

                foreach ($this->diff_lines as $line) {
                    JournalItem::create([
                        'journal_id'    => $correction->id,
                        'account_id'    => $line['account_id'],
                        'debit'         => $line['entry_type'] === 'debit' ? $line['amount'] : '0.0000',
                        'credit'        => $line['entry_type'] === 'credit' ? $line['amount'] : '0.0000',
                        'currency'      => $original->currency,
                        'exchange_rate' => $original->exchange_rate,
                        'shop_id'       => $shopId,
                    ]);
                }

                Log::info('Journal corrected successfully', [
                    'original_id'   => $original->id,
                    'correction_id' => $correction->id,
                ]);
            });

            $this->showSuccess('更正分錄已建立並完成過帳');
            $this->redirect(route('accountings.journals.index'), navigate: true);
        } catch (\Throwable $e) {
            Log::error('JournalCorrect save failed', [
                'error'       => $e->getMessage(),
                'original_id' => $this->originalJournalId,
            ]);
            $this->showErrorAlert('更正程序失敗', $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.accountings.journal-correct');
    }
}