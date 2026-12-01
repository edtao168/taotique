<?php

// 檔案完整路徑：app/Livewire/Settings/Categories/Index.php

namespace App\Livewire\Settings\Categories;

use App\Models\CategoryDefinition;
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
    public ?CategoryDefinition $editingItem = null;

    // 表單欄位
    public $code, $name, $remark;

    public function render()
    {
        $headers = [
            ['key' => 'code', 'label' => '大類', 'class' => 'w-32 font-mono text-primary'],
            ['key' => 'name', 'label' => '類別名稱'],
            ['key' => 'remark', 'label' => '備註'],
            ['key' => 'actions', 'label' => '', 'sortable' => false],
        ];

        $rows = CategoryDefinition::query()
            ->when($this->search, function ($q) {
                return $q->where(function ($query) {
                    $query->where('name', 'like', "%{$this->search}%")
                        ->orWhere('code', 'like', "%{$this->search}%");
                });
            })
            ->get();

        return view('livewire.settings.categories.index', [
            'rows' => $rows,
            'headers' => $headers,
        ]);
    }

    public function create()
    {
        // 強制清空所有欄位與編輯目標
        $this->reset(['code', 'name', 'remark', 'editingItem']);
        $this->myModal = true;
    }

    public function edit(CategoryDefinition $item)
    {
        $this->editingItem = $item;
        $this->code = $item->code;
        $this->name = $item->name;
        $this->remark = $item->remark;
        $this->myModal = true;
    }

    public function save()
    {
        if ($this->editingItem) {
            // 編輯模式：大類 code 鎖定不修改，僅驗證並更新類別名稱與備註
            $validated = $this->validate([
                'name' => ['required', 'string', 'max:255'],
                'remark' => ['nullable', 'string', 'max:255'],
            ]);

            $this->editingItem->update([
                'name' => $validated['name'],
                'remark' => $validated['remark'],
            ]);

            $this->success('類別已更新');
        } else {
            // 新增模式：驗證大類 code 長度與唯一性
            $validated = $this->validate([
                'code' => ['required', 'string', 'size:1', Rule::unique('category_definitions', 'code')],
                'name' => ['required', 'string', 'max:255'],
                'remark' => ['nullable', 'string', 'max:255'],
            ]);

            CategoryDefinition::create($validated);
            $this->success('新類別已建立');
        }

        $this->reset(['code', 'name', 'remark', 'editingItem', 'myModal']);
    }

    public function delete(CategoryDefinition $item)
    {
        // 不論 products.is_active 為何（啟用或停用皆檢查），只要有商品使用此大類即禁止刪除
        $usedCount = Product::query()
            ->where('category_code', $item->code)
            ->count();

        if ($usedCount > 0) {
            // 透過 WithAlert 派發 swal:alert，需手動點擊關閉
            $this->showErrorAlert(
                '無法刪除類別',
                "此類別已有 {$usedCount} 筆商品使用（含停用商品），無法刪除。"
            );
            return;
        }

        $item->delete();
        $this->success('類別已刪除');
    }
}