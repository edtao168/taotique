<?php

// 檔案完整路徑：app/Livewire/Products/Edit.php

namespace App\Livewire\Products;

use App\Models\Product;
use App\Models\ProductImage;
use App\Traits\HasProductMedia;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithFileUploads;
use Mary\Traits\Toast;

class Edit extends Component
{
    use Toast, WithFileUploads, HasProductMedia;

    public Product $product;
    public $is_unique;
    public $name;
    public $price;
    public $cost;
    public $unit;
    public $min_stock;
    public $remark;
    public $is_active;
    public $new_media = [];
    public $temp_media = [];
    public $isUploading = false;
    public $deletingMediaId = null;

    /*
     * 程式統一用 media 取代 image，image 來自 product_images
     */
    public function mount()
    {
        $this->is_unique = $this->product->is_unique;
        $this->name = $this->product->name;
        $this->price = $this->product->price;
        // 統一以 4 位小數顯示與編輯平均成本，避免瀏覽器 step="0.01" 擋下 4 位小數數值
        $this->cost = number_format((float) ($this->product->cost ?? 0), 4, '.', '');
        $this->unit = $this->product->unit;
        $this->min_stock = $this->product->min_stock;
        $this->remark = $this->product->remark;
        $this->is_active = $this->product->is_active;
    }

    public function updatedTempMedia()
    {
        // 防止空值或非陣列
        if (empty($this->temp_media)) {
            return;
        }

        $files = is_array($this->temp_media) ? $this->temp_media : [$this->temp_media];
        $files = array_filter($files);

        if (empty($files)) {
            return;
        }

        // 檢查檔案大小（手機拍攝的圖片可能較大）
        foreach ($files as $file) {
            if ($file instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile) {
                $maxSize = 20 * 1024 * 1024; // 20MB
                if ($file->getSize() > $maxSize) {
                    $this->error('檔案 ' . $file->getClientOriginalName() . ' 超過 20MB 限制');
                    $this->reset('temp_media');
                    return;
                }
            }
        }

        try {
            // 呼叫 Trait 中的上傳方法
            $this->uploadMedia($this->product, $files);

            // 清空暫存
            $this->reset('temp_media');

            // 重新整理產品資料
            $this->product->refresh();

            $this->success('媒體上傳成功！');
        } catch (\Exception $e) {
            \Log::error('媒體上傳失敗', [
                'product_id' => $this->product->id,
                'error' => $e->getMessage(),
            ]);
            $this->error('上傳失敗：' . $e->getMessage());
            $this->reset('temp_media');
        }
    }

    // 集中定義完整驗證規則，供 save() 統一呼叫
    protected function rules()
    {
        $rules = [
            'is_unique' => 'boolean',
            'name' => 'required|min:2',
            'price' => 'required|numeric|min:0',
            'unit' => 'required',
            'min_stock' => 'required|integer|min:0',
            'is_active' => 'boolean',
            'remark' => 'nullable|string',
            'new_media.*' => [
                'nullable',
                'mimetypes:' . config('business.media.media_mimetypes'),
                'max:' . config('business.media.media_max_kb'),
            ],
        ];

        // 僅店主可修改平均成本，並支援最多 4 位小數的數值
        if (optional(auth()->user())->role === 'owner') {
            $rules['cost'] = ['required', 'numeric', 'min:0', 'regex:/^\d+(\.\d{1,4})?$/'];
        }

        return $rules;
    }

    public function deleteImage(ProductImage $image)
    {
        $this->deletingMediaId = $image->id;

        $this->deleteMedia($image);
        $this->product->load('images');
        $this->deletingMediaId = null;
        $this->success("媒體已刪除");
    }

    public function deleteTempMedia($index)
    {
        $this->deletingMediaId = 'temp_' . $index;

        if (isset($this->new_media[$index])) {
            unset($this->new_media[$index]);
            $this->new_media = array_values($this->new_media);
            $this->success("臨時媒體已移除");
        }

        $this->deletingMediaId = null;
    }

    public function save()
    {
        // 直接使用 rules()，確保驗證規則只有一份來源
        $this->validate();

        $updateData = [
            'is_unique' => (bool) $this->is_unique,
            'name' => $this->name,
            'price' => $this->price,
            'unit' => $this->unit,
            'min_stock' => $this->min_stock,
            'remark' => $this->remark,
            'is_active' => (bool) $this->is_active,
        ];

        if (optional(auth()->user())->role === 'owner') {
            // 寫入前統一格式化為 4 位小數字串，配合 DECIMAL(16,4) 精度
            $updateData['cost'] = number_format((float) $this->cost, 4, '.', '');
        }

        $this->product->update($updateData);
        $this->uploadMedia($this->product, $this->new_media);

        $this->reset(['new_media', 'temp_media']);
        $this->success('商品資訊與媒體更新成功！', redirectTo: route('products.index'));
    }

    public function setPrimary($imageId)
    {
        DB::transaction(function () use ($imageId) {
            ProductImage::where('product_id', $this->product->id)->update(['is_primary' => false]);
            ProductImage::where('id', $imageId)->update(['is_primary' => true]);
        });

        $this->product->load('images');
        $this->success("首圖已更新");
    }

    public function setTempPrimary($index)
    {
        if (isset($this->new_media[$index])) {
            $target = $this->new_media[$index];
            unset($this->new_media[$index]);
            array_unshift($this->new_media, $target);
            $this->new_media = array_values($this->new_media);
            $this->success("已預設該媒體為首圖");
        }
    }

    public function render()
    {
        $this->product->load('images');
        return view('livewire.products.edit');
    }
}