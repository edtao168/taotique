<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. 檢查並移除外鍵（如果存在的話）
        // 我們透過查詢 information_schema 來確認外鍵是否存在
        $foreignKeyExists = DB::select("
            SELECT CONSTRAINT_NAME 
            FROM information_schema.TABLE_CONSTRAINTS 
            WHERE TABLE_SCHEMA = DATABASE() 
            AND TABLE_NAME = 'products' 
            AND CONSTRAINT_NAME = 'products_category_code_foreign'
            AND CONSTRAINT_TYPE = 'FOREIGN KEY'
        ");

        if (!empty($foreignKeyExists)) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropForeign(['category_code']);
            });
        }

        // 2. 檢查 category_definitions 的主鍵狀態
        // 如果 primary key 還是只有 code，才進行修改
        $primaryKey = DB::select("
            SHOW KEYS FROM category_definitions WHERE Key_name = 'PRIMARY'
        ");
        
        // 判斷目前主鍵的欄位數量
        if (count($primaryKey) == 1) {
            Schema::table('category_definitions', function (Blueprint $table) {
                $table->dropPrimary('category_definitions_code_primary');
                $table->primary(['tenant_id', 'code']);
            });
        }
    }

    public function down(): void
    {
        Schema::table('category_definitions', function (Blueprint $table) {
            $table->dropPrimary('category_definitions_tenant_id_code_primary');
            $table->primary('code');
        });
    }
};