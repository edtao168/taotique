<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_rules', function (Blueprint $table) {
            // 1. 先刪除舊的 event_type 欄位（如果這是你要替換的目標）
            // 注意：如果你還要保留 event_type，請跳過這行
            // $table->dropColumn('event_type');

            // 2. 新增 name 與 remark，放在 tenant_id 後面
            if (!Schema::hasColumn('accounting_rules', 'name')) {
                $table->string('name', 100)->nullable()->after('event_type')->comment('規則名稱');
            }

            // 3. 調整 shop_id 的預設值（如果你覺得原本的 '1' 不好，可以改為 nullable）
            // 但因為你原本就有預設值，這裡先不動，只調整欄位順序
            // $table->unsignedBigInteger('shop_id')->default(1)->change();

            // 4. 確保 is_active 有索引（原本 SQL 已經有，這裡可選）
            if (!Schema::hasColumn('accounting_rules', 'is_active')) {
                $table->boolean('is_active')->default(true);
            }
        });
    }

    public function down(): void
    {
        Schema::table('accounting_rules', function (Blueprint $table) {
            $table->dropColumn(['name']);
        });
    }
};