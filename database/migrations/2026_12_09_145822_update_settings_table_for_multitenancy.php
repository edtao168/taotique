<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            // 1. 移除舊的 key 主鍵
            $table->dropPrimary(['key']);

            // 2. 新增遞增的 id 作為主鍵
            $table->id()->first(); // first() 會把 id 放到第一欄

            // 3. 把 key 改為普通的字串欄位，並加入複合唯一鍵 (tenant_id + key)
            $table->unique(['tenant_id', 'key'], 'settings_tenant_key_unique');
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            // 還原：移除 id、移除複合唯一鍵、把 key 設回主鍵
            $table->dropUnique('settings_tenant_key_unique');
            $table->dropColumn('id');
            $table->primary('key');
        });
    }
};