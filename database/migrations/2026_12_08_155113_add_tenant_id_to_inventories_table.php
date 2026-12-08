<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventories', function (Blueprint $table) {
            // 在 id 後面加上 tenant_id，允許為空以相容舊資料
            $table->foreignId('tenant_id')
                  ->nullable()
                  ->after('id')
                  ->constrained('tenants')
                  ->onDelete('cascade');
        });

        // 💡 小技巧：自動幫舊資料補上 tenant_id = 1（假設你目前只有一個租戶）
        // 這樣你就不用進 Tinker 手動 update 了
        DB::table('inventories')->update(['tenant_id' => 1]);
    }

    public function down(): void
    {
        Schema::table('inventories', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
            $table->dropColumn('tenant_id');
        });
    }
};