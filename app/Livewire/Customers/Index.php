<?php

namespace App\Livewire\Customers;

use App\Models\Customer;
use App\Traits\WithAlert;
use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Database\Eloquent\Builder;

class Index extends Component
{
    use WithPagination, WithAlert;

    public string $search = '';
    public bool $drawer = false;
    public bool $isReadOnly = false;
    public array $customerSales = [];
    
    public ?Customer $customer = null;

    public array $formData = [
        'name' => '',
        'phone' => '',
        'notes' => '', // 
    ];

    public function showCreate()
    {
        $this->isReadOnly = false;
        $this->customer = null;
        
        $this->formData = [
            'name' => '',
            'phone' => '',
            'notes' => '',
        ];
        
        $this->drawer = true;
    }

    public function edit(Customer $customer)
    {
        $this->isReadOnly = false;
        $this->customer = $customer;
        
        $this->formData = [
            'name' => $customer->name,
            'phone' => $customer->phone,
            'notes' => $customer->notes,
        ];
        
        $this->drawer = true;
    }

    public function save()
    {
        $validated = $this->validate([
            'formData.name' => 'required|min:2',
            'formData.phone' => 'nullable',
            'formData.notes' => 'nullable',
        ]);

        if ($this->customer) {
            $this->customer->update($this->formData);
            $this->showSuccess('客戶資料已更新');
        } else {
            Customer::create($this->formData);
            $this->showSuccess('客戶資料已建立');
        }

        $this->drawer = false;
    }

    public function delete(Customer $customer)
    {
        if ($customer->sales()->exists()) {
            $this->showErrorAlert('無法刪除', '該客戶已有銷售紀錄，無法刪除。');
            return;
        }

        $customer->delete();
        $this->showSuccess('客戶資料已移至回收桶');
    }
    
    public function showDetails($id)
    {
        $this->isReadOnly = true;
        
        $customer = Customer::with(['sales' => function($q) {
            $q->latest()->limit(5);
        }])->findOrFail($id);

        $this->formData = [
            'name'   => $customer->name,
            'phone'  => $customer->phone,
            'notes'  => $customer->notes,
        ];

        $this->customerSales = $customer->sales->toArray();
        $this->drawer = true;
    }
    
    public function render()
    {
        $headers = [
            ['key' => 'id', 'label' => '#', 'class' => 'w-1'],
            ['key' => 'name', 'label' => '客戶姓名'],
            ['key' => 'phone', 'label' => '聯絡電話'],
            ['key' => 'customer_paid_sum', 'label' => '顧客實付(累計)'],
            ['key' => 'actual_received_sum', 'label' => '我方實收(累計)'],
        ];

        $customers = Customer::query()
            ->withSum('sales as customer_paid_sum', 'customer_total')
            ->withSum('sales as actual_received_sum', 'final_net_amount')
            ->when($this->search, function (Builder $q) {
                $q->where(function (Builder $sub) {
                    $sub->where('name', 'like', "%{$this->search}%")
                        ->orWhere('phone', 'like', "%{$this->search}%")
                        ->orWhere('notes', 'like', "%{$this->search}%"); // 👈 把 notes 也納入搜尋
                });
            })
            ->latest()
            ->paginate(10);

        return view('livewire.customers.index', [
            'customers' => $customers,
            'headers' => $headers
        ]);
    }
}