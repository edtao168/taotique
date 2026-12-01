{{-- 檔案完整路徑：resources/views/livewire/settings/categories/index.blade.php --}}
<div>
    <x-header title="產品類別設定" subtitle="管理 SKU 編碼的第一碼定義：大類" separator>
        <x-slot:actions>
            <x-input wire:model.live="search" placeholder="搜尋..." icon="o-magnifying-glass" />
            <x-button label="回首頁" icon="o-home" :link="route('dashboard')" />
            <x-button label="新增類別" wire:click="create" icon="o-plus" class="btn-primary" />
        </x-slot:actions>
    </x-header>

    <x-card padding="none">
        {{-- PC 端表格：點擊整列即修改，移除右側鉛筆按鈕 --}}
        <div class="hidden md:block">
            <x-table :headers="$headers" :rows="$rows" @row-click="$wire.edit($event.detail.code)" class="cursor-pointer">
                @scope('cell_actions', $item)
                    <div class="flex gap-2 justify-end">
                        <x-button icon="o-trash" wire:click.stop="delete('{{ $item->code }}')"
                            wire:confirm="確定要刪除嗎？" class="btn-sm btn-ghost text-error" />
                    </div>
                @endscope
            </x-table>
        </div>

        {{-- 手機端卡片：點擊卡片內容即修改，移除旁側鉛筆按鈕 --}}
        <div class="md:hidden">
            @foreach($rows as $item)
                <div class="p-4 border-b border-base-200 last:border-none">
                    <div class="flex justify-between items-center gap-2">
                        {{-- 點擊區域：整合 Code 與 Name --}}
                        <div wire:click="edit('{{ $item->code }}')" class="flex-1 cursor-pointer">
                            <div class="flex items-center gap-2">
                                <span class="badge badge-primary font-mono font-bold">{{ $item->code }}</span>
                                <span class="text-lg font-bold">{{ $item->name }}</span>
                            </div>
                            @if($item->remark)
                                <p class="text-xs text-gray-400 mt-1">{{ $item->remark }}</p>
                            @endif
                        </div>

                        {{-- 操作按鈕 --}}
                        <div class="flex gap-1">
                            <x-button icon="o-trash" wire:click.stop="delete('{{ $item->code }}')"
                                wire:confirm="確定要刪除嗎？" class="btn-sm btn-ghost text-error" />
                        </div>
                    </div>
                </div>
            @endforeach

            @if($rows->isEmpty())
                <div class="p-8 text-center text-gray-400">目前沒有符合的類別定義</div>
            @endif
        </div>
    </x-card>

    <x-modal wire:model="myModal" separator>
        <x-slot:title>
            {{ $editingItem ? '修改類別' : '新增類別' }}
        </x-slot:title>

        <div class="grid gap-4">
            @if($editingItem)
                <div class="text-xs opacity-70 bg-base-200 px-3 py-2 rounded">
                    大類編碼為 SKU 第一碼，建立後不允許修改。
                </div>
            @endif

            {{-- 編輯時鎖定大類 code，不可修改 --}}
            <x-input
                label="大類"
                wire:model="code"
                maxlength="1"
                :readonly="(bool) $editingItem"
                :disabled="(bool) $editingItem"
                class="{{ $editingItem ? 'bg-base-200' : '' }}" />
            <x-input label="類別名稱" wire:model="name" autofocus />
            <x-input label="備註" wire:model="remark" />
        </div>
        <x-slot:actions>
            <x-button label="取消" @click="$wire.myModal = false" />
            <x-button label="儲存" wire:click="save" class="btn-primary" spinner="save" />
        </x-slot:actions>
    </x-modal>
</div>