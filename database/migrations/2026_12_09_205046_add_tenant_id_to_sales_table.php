<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. 新增 tenant_id 欄位，加在 id 後面，並允許為空以相容舊資料
        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('tenant_id')
                  ->nullable()
                  ->after('id')
                  ->constrained('tenants')
                  ->onDelete('cascade');
        });

        // 2. 補齊舊資料的 tenant_id (透過 shops 表關聯補齊)
        DB::table('sales')
            ->whereNull('tenant_id')
            ->update([
                'tenant_id' => DB::raw('(SELECT tenant_id FROM shops WHERE shops.id = sales.shop_id)')
            ]);
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
            $table->dropColumn('tenant_id');
        });
    }
};