<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. conversions 加上 tenant_id
        Schema::table('conversions', function (Blueprint $table) {
            $table->foreignId('tenant_id')
                  ->nullable()
                  ->after('id')
                  ->constrained('tenants')
                  ->onDelete('cascade');
        });

        // 2. conversion_items 加上 tenant_id
        Schema::table('conversion_items', function (Blueprint $table) {
            $table->foreignId('tenant_id')
                  ->nullable()
                  ->after('id')
                  ->constrained('tenants')
                  ->onDelete('cascade');
        });

        // 3. 補齊 conversions 的 tenant_id (透過 shops 表)
        DB::table('conversions')
            ->whereNull('tenant_id')
            ->update([
                'tenant_id' => DB::raw('(SELECT tenant_id FROM shops WHERE shops.id = conversions.shop_id)')
            ]);

        // 4. 補齊 conversion_items 的 tenant_id (透過 conversions 表)
        DB::table('conversion_items')
            ->whereNull('tenant_id')
            ->update([
                'tenant_id' => DB::raw('(SELECT tenant_id FROM conversions WHERE conversions.id = conversion_items.conversion_id)')
            ]);
    }

    public function down(): void
    {
        Schema::table('conversion_items', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
            $table->dropColumn('tenant_id');
        });

        Schema::table('conversions', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
            $table->dropColumn('tenant_id');
        });
    }
};