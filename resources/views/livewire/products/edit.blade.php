{{-- 檔案完整路徑：resources/views/livewire/products/edit.blade.php --}}
<div class="p-6">
    <x-header title="修改商品資料" subtitle="正在編輯：{{ $product->sku }}" separator>
        <x-slot:actions>
            <x-button label="返回列表" icon="o-arrow-left" :link="route('products.index')" />
        </x-slot:actions>
    </x-header>

    {{-- 使用 grid 將頁面分為兩大部分 --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- 左側：基本資料表單 --}}
        <div class="lg:col-span-1 rounded-xl shadow-md border border-base-300">
            <x-card title="基本資訊" shadow border>
                <x-form wire:submit="save">
                    <x-input label="商品 SKU" value="{{ $product->sku }}" icon="o-finger-print" readonly class="bg-base-200 font-mono" />

                    <x-input label="商品名稱" wire:model="name" icon="o-pencil" />

                    <div class="grid {{ auth()->user()->role === 'owner' ? 'grid-cols-2' : 'grid-cols-1' }} gap-4">
                        @if(auth()->user()->role === 'owner')
                            <x-input
                                label="平均成本"
                                wire:model="cost"
                                prefix="$"
                                type="number"
                                step="0.0001"
                                min="0"
                                class="text-error font-bold"
                                hint="僅店主可見；本欄位由系統自動生成，原則上不應該人工修改，自行調整可能影響帳務一致性。"
                            />
                        @endif
                        <x-input label="零售價" wire:model="price" prefix="$" type="number" step="0.01" min="0" />
                    </div>

                    <div class="grid grid-cols-2 gap-4 items-start">
                        <x-input label="單位" wire:model="unit" />
                        <x-input label="警戒庫存" wire:model="min_stock" type="number" min="0" />
                    </div>

                    <div class="grid grid-cols-2 gap-4 items-center py-2">
                        <x-checkbox label="孤品" wire:model="is_unique" tight />
                        <x-checkbox label="啟用銷售" wire:model="is_active" tight />
                    </div>

                    <x-textarea label="備註說明" wire:model="remark" rows="3" />

                    <x-slot:actions>
                        <x-button label="取消" :link="route('products.index')" />
                        <x-button label="儲存變更" class="btn-primary" type="submit" spinner="save" icon="o-check" />
                    </x-slot:actions>
                </x-form>
            </x-card>
        </div>

        {{-- 右側：媒體管理 (相簿與影片) --}}
        <div class="lg:col-span-2">
            <x-media-manager :product="$product" :temp_media="$new_media" :editable="true" />
        </div>
    </div>
</div>