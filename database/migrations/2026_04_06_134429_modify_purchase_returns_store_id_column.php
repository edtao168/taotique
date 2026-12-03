<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('purchase_returns', 'store_id') && ! Schema::hasColumn('purchase_returns', 'shop_id')) {
            Schema::table('purchase_returns', function (Blueprint $table) {
                $table->renameColumn('store_id', 'shop_id');
            });
        }

        if (Schema::hasColumn('purchase_return_items', 'store_id') && ! Schema::hasColumn('purchase_return_items', 'shop_id')) {
            Schema::table('purchase_return_items', function (Blueprint $table) {
                $table->renameColumn('store_id', 'shop_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('purchase_returns', 'shop_id') && ! Schema::hasColumn('purchase_returns', 'store_id')) {
            Schema::table('purchase_returns', function (Blueprint $table) {
                $table->renameColumn('shop_id', 'store_id');
            });
        }

        if (Schema::hasColumn('purchase_return_items', 'shop_id') && ! Schema::hasColumn('purchase_return_items', 'store_id')) {
            Schema::table('purchase_return_items', function (Blueprint $table) {
                $table->renameColumn('shop_id', 'store_id');
            });
        }
    }
};