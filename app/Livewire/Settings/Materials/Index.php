<?php

// 檔案完整路徑：app/Livewire/Settings/Materials/Index.php

namespace App\Livewire\Settings\Materials;

use App\Models\MaterialDefinition;
use App\Models\Product;
use App\Traits\WithAlert;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Mary\Traits\Toast;

class Index extends Component
{
    use Toast, WithAlert;

    public $search = '';
    public bool $myModal = false;
    public ?MaterialDefinition $editingItem = null;

    public $bb_code, $c_code, $name, $market_names;

    // 新增時清空表單與編輯狀態，避免殘留先前資料
    public function create()
    {
        $this->reset(['bb_code', 'c_code', 'name', 'market_names', 'editingItem']);
        $this->myModal = true;
    }

    public function render()
    {
        $headers = [
            ['key' => 'bb_code', 'label' => '代碼', 'class' => 'w-20 font-mono text-primary'],
            ['key' => 'c_code', 'label' => '細分', 'class' => 'w-20 font-mono text-primary'],
            ['key' => 'name', 'label' => '材質名稱'],
            ['key' => 'market_names', 'label' => '商業名稱'],
            ['key' => 'actions', 'label' => '', 'sortable' => false],
        ];

        $rows = MaterialDefinition::query()
            ->when($this->search, function ($q) {
                return $q->where(function ($query) {
                    $query->where('name', 'like', "%{$this->search}%")
                        ->orWhere('bb_code', 'like', "%{$this->search}%")
                        ->orWhere('market_names', 'like', "%{$this->search}%");
                });
            })
            ->get();

        return view('livewire.settings.materials.index', [
            'rows' => $rows,
            'headers' => $headers,
        ]);
    }

    public function edit(MaterialDefinition $item)
    {
        $this->editingItem = $item;
        $this->bb_code = $item->bb_code;
        $this->c_code = $item->c_code;
        $this->name = $item->name;
        $this->market_names = $item->market_names;
        $this->myModal = true;
    }

    public function save()
    {
        if ($this->editingItem) {
            // 編輯模式：bb_code 與 c_code 鎖定不修改，僅驗證並更新名稱與商業名稱
            $validated = $this->validate([
                'name' => ['required', 'string', 'max:255'],
                'market_names' => ['nullable', 'string', 'max:255'],
            ]);

            $this->editingItem->update([
                'name' => $validated['name'],
                'market_names' => $validated['market_names'],
            ]);

            $this->success('材質已更新');
        } else {
            // 新增模式：驗證 bb_code 與 c_code，並檢查兩者組合是否已存在
            $validated = $this->validate([
                'bb_code' => ['required', 'string', 'size:2'],
                'c_code' => [
                    'required',
                    'string',
                    'size:1',
                    Rule::unique('material_definitions', 'c_code')
                        ->where(fn ($query) => $query->where('bb_code', $this->bb_code)),
                ],
                'name' => ['required', 'string', 'max:255'],
                'market_names' => ['nullable', 'string', 'max:255'],
            ]);

            MaterialDefinition::create($validated);
            $this->success('材質已新增');
        }

        $this->reset(['bb_code', 'c_code', 'name', 'market_names', 'editingItem', 'myModal']);
    }

    public function delete(MaterialDefinition $item)
    {
        // 不論 products.is_active 為何（啟用或停用皆檢查），只要有商品使用此材質即禁止刪除
        $usedCount = Product::query()
            ->where('bb_code', $item->bb_code)
            ->where('c_code', $item->c_code)
            ->count();

        if ($usedCount > 0) {
            // 透過 WithAlert 派發 swal:alert，確保錯誤提示需由使用者手動點擊關閉
            $this->showErrorAlert(
                '無法刪除材質',
                "此材質已有 {$usedCount} 筆商品使用（含停用商品），無法刪除。"
            );
            return;
        }

        $item->delete();
        $this->success('材質已刪除');
    }
}