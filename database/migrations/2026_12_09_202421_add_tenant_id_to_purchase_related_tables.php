<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. 為四張表新增 tenant_id 欄位
        $tables = ['purchases', 'purchase_returns', 'purchase_items', 'purchase_return_items'];
        
        foreach ($tables as $table) {
            if (!Schema::hasColumn($table, 'tenant_id')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->foreignId('tenant_id')
                              ->nullable()
                              ->after('id')
                              ->constrained('tenants')
                              ->onDelete('cascade');
                });
            }
        }

        // 2. 補齊舊資料的 tenant_id (透過父表關聯補齊)
        // 2.1 補齊 purchases
        DB::table('purchases')
            ->whereNull('tenant_id')
            ->update([
                'tenant_id' => DB::raw('(SELECT tenant_id FROM shops WHERE shops.id = purchases.shop_id)')
            ]);

        // 2.2 補齊 purchase_returns
        DB::table('purchase_returns')
            ->whereNull('tenant_id')
            ->update([
                'tenant_id' => DB::raw('(SELECT tenant_id FROM purchases WHERE purchases.id = purchase_returns.purchase_id)')
            ]);

        // 2.3 補齊 purchase_items
        DB::table('purchase_items')
            ->whereNull('tenant_id')
            ->update([
                'tenant_id' => DB::raw('(SELECT tenant_id FROM purchases WHERE purchases.id = purchase_items.purchase_id)')
            ]);

        // 2.4 補齊 purchase_return_items
        DB::table('purchase_return_items')
            ->whereNull('tenant_id')
            ->update([
                'tenant_id' => DB::raw('(SELECT tenant_id FROM purchase_returns WHERE purchase_returns.id = purchase_return_items.purchase_return_id)')
            ]);
    }

    public function down(): void
    {
        $tables = ['purchases', 'purchase_returns', 'purchase_items', 'purchase_return_items'];
        
        foreach ($tables as $table) {
            if (Schema::hasColumn($table, 'tenant_id')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    // 因為是 nullable 的外鍵，移除前先 drop 外鍵再 drop 欄位
                    $blueprint->dropForeign(['tenant_id']);
                    $blueprint->dropColumn('tenant_id');
                });
            }
        }
    }
};