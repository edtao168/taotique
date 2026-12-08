{{-- resources/views/livewire/settings/users/user-management.blade.php --}}
<div>
    {{-- 頁首標題與主要操作 --}}
    <x-header title="人員與帳號管理" subtitle="整合團隊成員檔案、營業據點與系統存取權限" separator>
        <x-slot:actions>
            <x-input
                wire:model.live.debounce.400ms="search"
                icon="o-magnifying-glass"
                placeholder="搜尋姓名、Email 或電話..."
                clearable
                class="w-full sm:w-64"
            />
            <x-button label="回首頁" icon="o-home" :link="route('dashboard')" />
            @if(auth()->user()->isOwner())
                <x-button label="新增成員帳號" wire:click="create" icon="o-plus" class="btn-primary" />
            @endif
        </x-slot:actions>
    </x-header>

    {{-- 頂部狀態統計與快速篩選列 --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
        <div wire:click="$set('statusFilter', 'all')" class="cursor-pointer transition-transform hover:-translate-y-0.5">
            <x-stat
                title="全部成員"
                value="{{ $totalCount }}"
                icon="o-users"
                description="租戶下所有登錄帳號"
                class="{{ $statusFilter === 'all' ? 'ring-2 ring-primary bg-base-100' : 'bg-base-100' }}"
            />
        </div>

        <div wire:click="$set('statusFilter', 'active')" class="cursor-pointer transition-transform hover:-translate-y-0.5">
            <x-stat
                title="可用"
                value="{{ $activeCount }}"
                icon="o-check-circle"
                description="允許登入與系統操作"
                class="{{ $statusFilter === 'active' ? 'ring-2 ring-success bg-base-100' : 'bg-base-100' }}"
            />
        </div>

        <div wire:click="$set('statusFilter', 'inactive')" class="cursor-pointer transition-transform hover:-translate-y-0.5">
            <x-stat
                title="已停用"
                value="{{ $inactiveCount }}"
                icon="o-no-symbol"
                description="已停止登入權限（含離職人員）"
                class="{{ $statusFilter === 'inactive' ? 'ring-2 ring-error bg-base-100' : 'bg-base-100' }}"
            />
        </div>
    </div>

    {{-- 電腦與手機統一卡片網格列表 --}}
    @if($users->isEmpty())
        <x-card class="bg-base-100 text-center py-12">
            <x-icon name="o-users" class="w-12 h-12 mx-auto text-base-content/30 mb-3" />
            <p class="text-base-content/60">目前沒有符合條件的人員帳號</p>
        </x-card>
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
            @foreach($users as $user)
                @php
                    $roleLabel = collect($this->roleOptions)->firstWhere('id', $user->role)['name'] ?? $user->role;
                    $lineId = data_get($user->contacts, 'line');
                    $wechatId = data_get($user->contacts, 'wechat');
                @endphp

                <x-card
                    wire:key="user-card-{{ $user->id }}"
                    @click="$wire.view({{ $user->id }})"
                    class="cursor-pointer transition-all hover:shadow-md border border-base-200 bg-base-100 {{ !$user->is_active ? 'opacity-75' : '' }}"
                >
                    {{-- 卡片上半部：頭像、姓名、角色與可用狀態 --}}
                    <div class="flex items-start gap-4">
                        <div class="shrink-0">
                            @if($user->photo_path)
                                <img
                                    src="{{ asset('storage/' . $user->photo_path) }}"
                                    alt="{{ $user->name }}"
                                    class="w-14 h-14 rounded-xl object-cover ring-2 ring-base-200"
                                />
                            @else
                                <x-avatar
                                    :placeholder="mb_substr($user->name, 0, 1)"
                                    class="!w-14 !h-14 bg-primary text-primary-content rounded-xl text-lg font-bold"
                                />
                            @endif
                        </div>

                        <div class="flex-1 min-w-0">
                            <div class="flex items-center justify-between gap-2">
                                <h3 class="font-bold text-base truncate {{ !$user->is_active ? 'line-through text-base-content/50' : '' }}">
                                    {{ $user->name }}
                                </h3>
                                <x-badge
                                    value="{{ $user->is_active ? '可用' : '停用' }}"
                                    class="{{ $user->is_active ? 'badge-success' : 'badge-error' }} badge-sm shrink-0"
                                />
                            </div>

                            <p class="text-xs text-base-content/60 truncate mt-0.5">{{ $user->email }}</p>

                            <div class="flex flex-wrap items-center gap-1.5 mt-2">
                                <x-badge :value="$roleLabel" class="badge-outline badge-sm" />
                                <x-badge :value="$user->shop->name ?? '未分配營業點'" icon="o-map-pin" class="badge-ghost badge-sm" />
                                @if($user->warehouse)
                                    <x-badge :value="$user->warehouse->name" icon="o-building-office" class="badge-ghost badge-sm" />
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- 卡片中段：聯絡方式與入職資訊摘要 --}}
                    <div class="mt-4 pt-3 border-t border-base-200/70 flex flex-wrap items-center justify-between gap-2 text-xs text-base-content/70">
                        <div class="flex items-center gap-1.5">
                            <x-icon name="o-phone" class="w-3.5 h-3.5 text-base-content/40" />
                            <span>{{ $user->phone ?: '未填電話' }}</span>
                        </div>

                        <div class="flex items-center gap-1.5">
                            @if(!empty($lineId))
                                <span class="badge badge-success badge-outline badge-xs">LINE</span>
                            @endif
                            @if(!empty($wechatId))
                                <span class="badge badge-info badge-outline badge-xs">微信</span>
                            @endif
                            @if($user->joined_at)
                                <span class="text-base-content/50">入職 {{ $user->joined_at->format('Y/m/d') }}</span>
                            @endif
                        </div>
                    </div>

                    {{-- 卡片底部操作列（阻止冒泡避免觸發詳情抽屜） --}}
                    <x-slot:actions>
                        <div class="w-full flex items-center justify-between" onclick="event.stopPropagation();">
                            <div class="flex items-center gap-2">
                                <x-checkbox
                                    label="可用"
                                    wire:click="toggleActive({{ $user->id }})"
                                    :checked="$user->is_active"
                                    :disabled="auth()->user()->role !== 'owner' || $user->id === auth()->id()"
                                    tight
                                />
                            </div>

                            <div class="flex items-center gap-1">
                                <x-button
                                    icon="o-pencil"
                                    label="編輯"
                                    wire:click="edit({{ $user->id }})"
                                    class="btn-ghost btn-xs text-primary"
                                />
                                @if($user->id !== auth()->id())
                                    <x-button
                                        icon="o-trash"
                                        wire:click="deleteMistakenAccount({{ $user->id }})"
                                        wire:confirm="確定這是誤建帳號並要直接刪除嗎？若已有歷史紀錄系統將自動阻擋。"
                                        class="btn-ghost btn-xs text-error"
                                        title="刪除誤建帳號"
                                    />
                                @endif
                            </div>
                        </div>
                    </x-slot:actions>
                </x-card>
            @endforeach
        </div>

        {{-- 分頁導覽 --}}
        <div class="mt-6">
            {{ $users->links() }}
        </div>
    @endif

    {{-- 檢視人員與帳號詳情抽屜（分區呈現） --}}
    <x-drawer wire:model="viewDrawer" title="人員與帳號詳情" right separator with-close-button class="w-11/12 md:w-1/3">
        @if($viewingUser)
            @php
                $viewRoleLabel = collect($this->roleOptions)->firstWhere('id', $viewingUser->role)['name'] ?? $viewingUser->role;
            @endphp
            <div class="pb-8">
                {{-- 頂部個人名片 --}}
                <div class="flex flex-col items-center py-6 bg-gradient-to-b from-primary/5 to-transparent rounded-xl mb-6">
                    <div class="relative mb-3">
                        @if($viewingUser->photo_path)
                            <img src="{{ asset('storage/' . $viewingUser->photo_path) }}" alt="{{ $viewingUser->name }}" class="w-28 h-28 rounded-full object-cover ring-4 ring-base-100 shadow-lg" />
                        @else
                            <div class="w-28 h-28 rounded-full bg-primary text-primary-content flex items-center justify-center text-3xl font-bold shadow-lg">
                                {{ mb_substr($viewingUser->name, 0, 1) }}
                            </div>
                        @endif
                        <div class="absolute bottom-0 right-0">
                            <x-badge
                                value="{{ $viewingUser->is_active ? '可用' : '已停用' }}"
                                class="{{ $viewingUser->is_active ? 'badge-success' : 'badge-error' }} badge-sm shadow"
                            />
                        </div>
                    </div>

                    <h2 class="text-xl font-bold">{{ $viewingUser->name }}</h2>
                    <p class="text-xs text-base-content/60 mt-0.5">{{ $viewingUser->email }}</p>
                    <span class="badge badge-outline mt-2">{{ $viewRoleLabel }}</span>
                </div>

                {{-- 分區一：帳號權限 --}}
                <div class="mb-5">
                    <h4 class="text-xs font-semibold uppercase tracking-wider text-base-content/50 mb-2 px-2">一、帳號權限</h4>
                    <div class="rounded-xl border border-base-200 divide-y divide-base-200">
                        <x-list-item :item="$viewingUser" no-separator no-hover>
                            <x-slot:avatar><x-icon name="o-map-pin" class="w-5 h-5 text-base-content/40" /></x-slot:avatar>
                            <x-slot:value>{{ $viewingUser->shop->name ?? '未分配營業點' }}</x-slot:value>
                            <x-slot:sub-value>預設所屬營業點</x-slot:sub-value>
                        </x-list-item>

                        <x-list-item :item="$viewingUser" no-separator no-hover>
                            <x-slot:avatar><x-icon name="o-arrows-right-left" class="w-5 h-5 text-base-content/40" /></x-slot:avatar>
                            <x-slot:value>{{ $viewingUser->currentShop->name ?? ($viewingUser->shop->name ?? '未設定') }}</x-slot:value>
                            <x-slot:sub-value>目前操作營業點</x-slot:sub-value>
                        </x-list-item>

                        <x-list-item :item="$viewingUser" no-separator no-hover>
                            <x-slot:avatar><x-icon name="o-building-office" class="w-5 h-5 text-base-content/40" /></x-slot:avatar>
                            <x-slot:value>{{ $viewingUser->warehouse->name ?? '未指定倉庫' }}</x-slot:value>
                            <x-slot:sub-value>預設出貨倉庫</x-slot:sub-value>
                        </x-list-item>
                    </div>
                </div>

                {{-- 分區二：個人／聯絡檔案 --}}
                <div>
                    <h4 class="text-xs font-semibold uppercase tracking-wider text-base-content/50 mb-2 px-2">二、個人／聯絡檔案</h4>
                    <div class="rounded-xl border border-base-200 divide-y divide-base-200">
                        <x-list-item :item="$viewingUser" no-separator no-hover>
                            <x-slot:avatar><x-icon name="o-phone" class="w-5 h-5 text-base-content/40" /></x-slot:avatar>
                            <x-slot:value>{{ $viewingUser->phone ?: '尚未填寫' }}</x-slot:value>
                            <x-slot:sub-value>聯絡電話</x-slot:sub-value>
                        </x-list-item>

                        <div class="grid grid-cols-2 divide-x divide-base-200">
                            <x-list-item :item="$viewingUser" no-separator no-hover>
                                <x-slot:avatar><x-icon name="o-chat-bubble-left" class="w-5 h-5 text-success" /></x-slot:avatar>
                                <x-slot:value>{{ data_get($viewingUser->contacts, 'line') ?: '-' }}</x-slot:value>
                                <x-slot:sub-value>Line ID</x-slot:sub-value>
                            </x-list-item>

                            <x-list-item :item="$viewingUser" no-separator no-hover>
                                <x-slot:avatar><x-icon name="o-chat-bubble-bottom-center-text" class="w-5 h-5 text-info" /></x-slot:avatar>
                                <x-slot:value>{{ data_get($viewingUser->contacts, 'wechat') ?: '-' }}</x-slot:value>
                                <x-slot:sub-value>微信 ID</x-slot:sub-value>
                            </x-list-item>
                        </div>

                        <x-list-item :item="$viewingUser" no-separator no-hover>
                            <x-slot:avatar><x-icon name="o-calendar" class="w-5 h-5 text-base-content/40" /></x-slot:avatar>
                            <x-slot:value>{{ $viewingUser->joined_at?->format('Y 年 m 月 d 日') ?? '尚未設定' }}</x-slot:value>
                            <x-slot:sub-value>入職日期</x-slot:sub-value>
                        </x-list-item>
                    </div>
                </div>
            </div>

            <x-slot:actions>
                <x-button label="關閉" @click="$wire.viewDrawer = false" class="btn-ghost" />
                <x-button label="編輯資料" icon="o-pencil" wire:click="edit({{ $viewingUser->id }})" class="btn-primary" />
            </x-slot:actions>
        @endif
    </x-drawer>

    {{-- 新增／編輯成員帳號抽屜（分區呈現「帳號權限」與「個人／聯絡檔案」） --}}
    <x-drawer wire:model="userDrawer" title="{{ $selectedUser ? '編輯成員帳號' : '新增成員帳號' }}" right separator with-close-button class="w-11/12 md:w-1/2 lg:w-2/5">
        <x-form wire:submit="save" class="space-y-6">
            {{-- 分區一：帳號權限 --}}
            <div class="p-4 rounded-xl border border-base-200 bg-base-100 space-y-4">
                <div class="flex items-center justify-between border-b border-base-200 pb-2">
                    <h3 class="font-bold text-sm flex items-center gap-2">
                        <x-icon name="o-shield-check" class="w-4 h-4 text-primary" />
                        <span>一、帳號權限</span>
                    </h3>
                    <x-toggle
                        label="帳號可用（允許登入）"
                        wire:model="is_active"
                        :disabled="$selectedUser && $selectedUser->id === auth()->id()"
                        right
                    />
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <x-input label="人員姓名" wire:model="name" icon="o-user" required />
                    <x-select label="角色權限" :options="$roleOptions" wire:model="role" icon="o-identification" required />
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <x-input label="登入 Email" wire:model="email" type="email" icon="o-envelope" required />
                    <x-input
                        label="登入密碼"
                        wire:model="password"
                        type="password"
                        icon="o-key"
                        hint="{{ $selectedUser ? '不修改密碼請留空' : '至少 8 位字元' }}"
                    />
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <x-select label="所屬營業點" :options="$shops" wire:model="shop_id" icon="o-map-pin" placeholder="請選擇營業點" />
                    <x-select label="預設出貨倉庫" :options="$warehouses" wire:model="warehouse_id" icon="o-building-office" placeholder="請選擇倉庫" />
                </div>
            </div>

            {{-- 分區二：個人／聯絡檔案 --}}
            <div class="p-4 rounded-xl border border-base-200 bg-base-100 space-y-4">
                <div class="border-b border-base-200 pb-2">
                    <h3 class="font-bold text-sm flex items-center gap-2">
                        <x-icon name="o-user-circle" class="w-4 h-4 text-primary" />
                        <span>二、個人／聯絡檔案</span>
                    </h3>
                </div>

                {{-- 頭像上傳與裁剪 --}}
                <div class="flex items-center gap-4">
                    <x-file
                        wire:model="photo"
                        accept="image/*"
                        crop-after-change
                        crop-save-text="確認裁剪"
                        crop-cancel-text="取消"
                        crop-title-text="調整頭像"
                        wire:key="user-photo-{{ $selectedUser?->id ?? 'new' }}"
                    >
                        <div class="h-24 w-24 rounded-full border-2 border-dashed border-primary flex flex-col items-center justify-center cursor-pointer hover:bg-base-200 overflow-hidden bg-base-100">
                            @if ($photo)
                                <img src="{{ $photo->temporaryUrl() }}" class="h-full w-full object-cover" />
                            @elseif ($photo_path)
                                <img src="{{ asset('storage/' . $photo_path) }}" class="h-full w-full object-cover" />
                            @else
                                <x-icon name="o-camera" class="w-6 h-6 text-primary mb-1" />
                                <span class="text-[11px] text-primary font-medium">上傳頭像</span>
                            @endif
                        </div>
                    </x-file>

                    <div class="text-xs text-base-content/60 space-y-1">
                        <p class="font-medium text-base-content/80">成員頭像照片</p>
                        <p>點擊左側圓框可上傳並裁剪照片（上限 2MB）。</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <x-input label="聯絡電話" wire:model="phone" icon="o-phone" placeholder="例如：0912-345-678" />
                    <x-datepicker label="入職日期" wire:model="joined_at" icon="o-calendar" />
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <x-input label="Line ID" wire:model="line_id" icon="o-chat-bubble-left" />
                    <x-input label="微信 ID" wire:model="wechat_id" icon="o-chat-bubble-bottom-center-text" />
                </div>
            </div>

            <x-slot:actions>
                <x-button label="取消" wire:click="closeDrawers" />
                <x-button label="儲存" type="submit" icon="o-check" class="btn-primary" spinner="save" />
            </x-slot:actions>
        </x-form>
    </x-drawer>
</div>