<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. 為 journals 加上 tenant_id
        Schema::table('journals', function (Blueprint $table) {
            $table->foreignId('tenant_id')
                  ->nullable()
                  ->after('id')
                  ->constrained('tenants')
                  ->onDelete('cascade');
        });

        // 2. 為 journal_items 加上 tenant_id
        Schema::table('journal_items', function (Blueprint $table) {
            $table->foreignId('tenant_id')
                  ->nullable()
                  ->after('id')
                  ->constrained('tenants')
                  ->onDelete('cascade');
        });

        // 3. 補上舊資料的 tenant_id
        // 因為 journals 的 shop_id 對應到 shops 表，我們可以透過 shops 找到 tenant_id
        DB::statement("
            UPDATE journals j
            JOIN shops s ON j.shop_id = s.id
            SET j.tenant_id = s.tenant_id
            WHERE j.tenant_id IS NULL
        ");

        // 4. 補上 journal_items 的 tenant_id (跟隨主檔)
        DB::statement("
            UPDATE journal_items ji
            JOIN journals j ON ji.journal_id = j.id
            SET ji.tenant_id = j.tenant_id
            WHERE ji.tenant_id IS NULL
        ");
    }

    public function down(): void
    {
        Schema::table('journal_items', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
            $table->dropColumn('tenant_id');
        });

        Schema::table('journals', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
            $table->dropColumn('tenant_id');
        });
    }
};