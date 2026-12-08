<?php // app/Livewire/Settings/Users/UserManagement.php

namespace App\Livewire\Settings\Users;

use App\Models\Shop;
use App\Models\User;
use App\Models\Warehouse;
use App\Traits\WithAlert;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class UserManagement extends Component
{
    use WithPagination, WithFileUploads, WithAlert;

    public bool $userDrawer = false;
    public bool $viewDrawer = false;

    public ?User $selectedUser = null;
    public ?User $viewingUser = null;

    // 搜尋與狀態篩選（all / active / inactive）
    public string $search = '';
    public string $statusFilter = 'all';
    public int $perPage = 12;

    // 一、帳號權限區欄位
    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $role = 'staff';
    public ?int $shop_id = null;
    public ?int $warehouse_id = null;
    public bool $is_active = true;

    // 二、個人／聯絡檔案區欄位（整合原 Partner）
    public ?string $phone = null;
    public ?string $joined_at = null;
    public ?string $line_id = null;
    public ?string $wechat_id = null;
    public $photo = null;
    public ?string $photo_path = null;

    public array $roleOptions = [
        ['id' => 'owner', 'name' => '店主 (Owner)'],
        ['id' => 'manager', 'name' => '經理 (Manager)'],
        ['id' => 'staff', 'name' => '店員 (Staff)'],
        ['id' => 'guest', 'name' => '來賓 (Guest)'],
    ];

    /**
     * 搜尋關鍵字異動時重設分頁
     */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * 狀態篩選異動時重設分頁
     */
    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    /**
     * 開啟人員與帳號詳情檢視抽屜
     */
    public function view(int $userId): void
    {
        $user = User::with(['shop', 'currentShop', 'warehouse'])->find($userId);
        if (!$user) {
            $this->showErrorAlert('找不到帳號', '指定的帳號不存在或已被移除。');
            return;
        }

        $this->viewingUser = $user;
        $this->viewDrawer = true;
    }

    /**
     * 開啟新增成員帳號抽屜並重設表單
     */
    public function create(): void
    {
        if (!auth()->user()?->isOwner()) {
            $this->showErrorAlert('權限不足', '只有店主（Owner）可以建立帳號。');
            return;
        }

        $this->resetForm();
        $this->is_active = true;
        $this->role = 'staff';
        $this->userDrawer = true;
    }

    /**
     * 開啟編輯成員帳號抽屜並載入既有資料
     */
    public function edit(int $userId): void
    {
        if (!auth()->user()?->isOwner()) {
            $this->showErrorAlert('權限不足', '只有店主（Owner）可以編輯帳號。');
            return;
        }

        $user = User::with(['shop', 'currentShop', 'warehouse'])->find($userId);
        if (!$user) {
            $this->showErrorAlert('找不到帳號', '指定的帳號不存在或已被移除。');
            return;
        }

        $this->viewDrawer = false;
        $this->selectedUser = $user;
        $this->name = (string) $user->name;
        $this->email = (string) $user->email;
        $this->password = '';
        $this->role = (string) ($user->role ?? 'staff');
        $this->shop_id = $user->shop_id;
        $this->warehouse_id = $user->warehouse_id;
        $this->is_active = (bool) $user->is_active;

        $this->phone = $user->phone;
        $this->joined_at = $user->joined_at?->format('Y-m-d');
        $this->line_id = data_get($user->contacts, 'line');
        $this->wechat_id = data_get($user->contacts, 'wechat');
        $this->photo = null;
        $this->photo_path = $user->photo_path;

        $this->userDrawer = true;
    }

    /**
     * 儲存帳號權限與個人／聯絡檔案
     */
    public function save(): void
    {
        if (!auth()->user()?->isOwner()) {
            $this->showErrorAlert('權限不足', '只有店主（Owner）可以儲存帳號設定。');
            return;
        }

        $ignoreId = $this->selectedUser?->id ?? 'NULL';

        $this->validate([
            'name'         => 'required|string|max:255',
            'email'        => "required|email|max:255|unique:users,email,{$ignoreId}",
            'password'     => $this->selectedUser ? 'nullable|min:8' : 'required|min:8',
            'role'         => 'required|string|max:50',
            'shop_id'      => 'nullable|exists:shops,id',
            'warehouse_id' => 'nullable|exists:warehouses,id',
            'is_active'    => 'boolean',
            'phone'        => 'nullable|string|max:50',
            'joined_at'    => 'nullable|date',
            'line_id'      => 'nullable|string|max:100',
            'wechat_id'    => 'nullable|string|max:100',
            'photo'        => 'nullable|image|max:2048',
        ]);

        // 防止店主在編輯自己時誤將自己設為停用
        if ($this->selectedUser && $this->selectedUser->id === auth()->id() && !$this->is_active) {
            $this->showWarningAlert('無法停用自身帳號', '不能停用目前登入中的店主帳號。');
            return;
        }

        $oldPhotoPath = $this->photo_path;
        $storedPhotoPath = $this->photo_path;
        if ($this->photo) {
            $storedPhotoPath = $this->photo->store('users', 'public');
        }

        // tenant_id 由 User 模型的 TenantScoped Trait 自動帶入與隔離
        $payload = [
            'name'         => $this->name,
            'email'        => $this->email,
            'role'         => $this->role,
            'shop_id'      => $this->shop_id,
            'warehouse_id' => $this->warehouse_id,
            'is_active'    => $this->is_active,
            'phone'        => $this->phone,
            'joined_at'    => $this->joined_at ?: null,
            'contacts'     => [
                'line'   => $this->line_id,
                'wechat' => $this->wechat_id,
            ],
            'photo_path'   => $storedPhotoPath,
        ];

        if (!empty($this->password)) {
            $payload['password'] = Hash::make($this->password);
        }

        try {
            DB::transaction(function () use ($payload) {
                if ($this->selectedUser) {
                    $target = User::lockForUpdate()->findOrFail($this->selectedUser->id);
                    $target->update($payload);
                } else {
                    $payload['current_shop_id'] = $this->shop_id;
                    User::create($payload);
                }
            }, 3);

            // 若有更換新頭像，移除舊檔案避免佔用空間
            if ($this->photo && !empty($oldPhotoPath) && $oldPhotoPath !== $storedPhotoPath) {
                Storage::disk('public')->delete($oldPhotoPath);
            }

            $this->showSuccess($this->selectedUser ? '帳號資料已更新' : '新帳號建立成功');
            $this->userDrawer = false;
            $this->resetForm();
        } catch (\Throwable $e) {
            Log::error('UserManagement save failed', [
                'error' => $e->getMessage(),
                'email' => $this->email,
            ]);
            $this->showErrorAlert('儲存帳號失敗', $e->getMessage());
        }
    }

    /**
     * 切換帳號可用／停用狀態（僅由 owner 決定；停用者禁止登入）
     */
    public function toggleActive(int $userId): void
    {
        if (!auth()->user()?->isOwner()) {
            $this->showErrorAlert('權限不足', '只有店主（Owner）可以變更帳號啟用狀態。');
            return;
        }

        if ($userId === auth()->id()) {
            $this->showWarningAlert('無法停用自身帳號', '不能停用自己的帳號。');
            return;
        }

        try {
            $newState = false;

            DB::transaction(function () use ($userId, &$newState) {
                $user = User::lockForUpdate()->findOrFail($userId);

                if ($user->id === auth()->id()) {
                    throw new \RuntimeException('不能停用自己的帳號。');
                }

                $newState = !$user->is_active;
                $user->update([
                    'is_active' => $newState,
                ]);
            }, 3);

            if ($this->viewingUser?->id === $userId) {
                $this->viewingUser = User::with(['shop', 'currentShop', 'warehouse'])->find($userId);
            }

            $this->showInfo($newState ? '帳號已設為可用' : '帳號已設為停用（禁止登入）');
        } catch (\Throwable $e) {
            $this->showErrorAlert('狀態切換失敗', $e->getMessage());
        }
    }

    /**
     * 直接刪除誤建帳號（若已有歷史關聯，外鍵會阻擋並提示改用停用）
     */
    public function deleteMistakenAccount(int $userId): void
    {
        if (!auth()->user()?->isOwner()) {
            $this->showErrorAlert('權限不足', '只有店主（Owner）可以刪除誤建帳號。');
            return;
        }

        if ($userId === auth()->id()) {
            $this->showWarningAlert('無法刪除自身帳號', '不能刪除目前登入中的帳號。');
            return;
        }

        try {
            $photoToDelete = null;

            DB::transaction(function () use ($userId, &$photoToDelete) {
                $user = User::lockForUpdate()->findOrFail($userId);

                if ($user->id === auth()->id()) {
                    throw new \RuntimeException('不能刪除目前登入中的帳號。');
                }

                $photoToDelete = $user->photo_path;
                $user->delete();
            }, 3);

            if (!empty($photoToDelete)) {
                Storage::disk('public')->delete($photoToDelete);
            }

            $this->showSuccess('誤建帳號已直接刪除');
            if ($this->viewingUser?->id === $userId) {
                $this->viewDrawer = false;
                $this->viewingUser = null;
            }
        } catch (QueryException $e) {
            $this->showErrorAlert('無法直接刪除', '此帳號已有歷史操作或單據紀錄，請改用「停用」功能。');
        } catch (\Throwable $e) {
            $this->showErrorAlert('刪除帳號失敗', $e->getMessage());
        }
    }

    /**
     * 關閉所有抽屜並清理表單暫存
     */
    public function closeDrawers(): void
    {
        $this->userDrawer = false;
        $this->viewDrawer = false;
        $this->viewingUser = null;
        $this->resetForm();
    }

    /**
     * 重設表單與暫存狀態
     */
    protected function resetForm(): void
    {
        $this->reset([
            'selectedUser',
            'name',
            'email',
            'password',
            'role',
            'shop_id',
            'warehouse_id',
            'is_active',
            'phone',
            'joined_at',
            'line_id',
            'wechat_id',
            'photo',
            'photo_path',
        ]);
    }

    /**
     * 渲染人員與帳號管理頁面
     */
    public function render()
    {
        if (!auth()->user()?->isOwner()) {
            abort(403, '只有店主可以管理帳號');
        }

        // TenantScoped 會自動過濾目前租戶的帳號
        $totalCount = User::count();
        $activeCount = User::where('is_active', true)->count();
        $inactiveCount = User::where('is_active', false)->count();

        $users = User::query()
            ->with(['shop', 'currentShop', 'warehouse'])
            ->when($this->statusFilter === 'active', fn($q) => $q->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn($q) => $q->where('is_active', false))
            ->when($this->search, function ($q) {
                $q->where(function ($sub) {
                    $sub->where('name', 'like', "%{$this->search}%")
                        ->orWhere('email', 'like', "%{$this->search}%")
                        ->orWhere('phone', 'like', "%{$this->search}%");
                });
            })
            ->orderByDesc('is_active')
            ->orderByDesc('id')
            ->paginate($this->perPage);

        return view('livewire.settings.users.user-management', [
            'users'         => $users,
            'totalCount'    => $totalCount,
            'activeCount'   => $activeCount,
            'inactiveCount' => $inactiveCount,
            'shops'         => Shop::orderBy('name')->get(),
            'warehouses'    => Warehouse::orderBy('name')->get(),
        ]);
    }
}