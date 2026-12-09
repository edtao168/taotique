<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. 先移除舊的外鍵（避免後續操作衝突）
        Schema::table('product_images', function (Blueprint $table) {
            $table->dropForeign(['product_id']);
        });

        // 2. 新增 tenant_id 欄位
        Schema::table('product_images', function (Blueprint $table) {
            // 加在 id 後面，並允許為空以相容舊資料
            $table->foreignId('tenant_id')
                  ->nullable()
                  ->after('id')
                  ->constrained('tenants') // 如果沒有 tenants 表，請把這行拿掉
                  ->onDelete('cascade');
        });

        // 3. 補上舊資料的 tenant_id (全部設為 1)
        DB::table('product_images')->update(['tenant_id' => 1]);
    }

    public function down(): void
    {
        Schema::table('product_images', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
            $table->dropColumn('tenant_id');
        });

        // 把外鍵加回去
        Schema::table('product_images', function (Blueprint $table) {
            $table->foreign('product_id')
                  ->references('id')
                  ->on('products')
                  ->onDelete('cascade');
        });
    }
};