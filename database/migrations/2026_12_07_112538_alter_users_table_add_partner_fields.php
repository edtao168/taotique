<?php
// 檔案路徑：database/migrations/xxxx_xx_xx_xxxxxx_alter_users_table_add_partner_fields.php（完整版）

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 執行遷移：補齊 Partner 整合欄位、重排欄位順序並添加註解
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // 1. 補齊原 Partner 整合後缺失的人員與聯絡欄位
            if (!Schema::hasColumn('users', 'phone')) {
                $table->string('phone', 50)->nullable()->after('email')->comment('聯絡電話');
            }
            if (!Schema::hasColumn('users', 'joined_at')) {
                $table->date('joined_at')->nullable()->after('is_active')->comment('入職日期');
            }
            if (!Schema::hasColumn('users', 'contacts')) {
                $table->json('contacts')->nullable()->after('joined_at')->comment('社群聯絡資訊（LINE、微信等 JSON）');
            }
            if (!Schema::hasColumn('users', 'photo_path')) {
                $table->string('photo_path')->nullable()->after('contacts')->comment('人員頭像儲存路徑');
            }
        });

        // 2. 調整既有欄位順序與補齊完整註解（保留 warehouse_id）
        Schema::table('users', function (Blueprint $table) {
            // 歸屬隔離區
            $table->unsignedBigInteger('tenant_id')->after('id')->comment('所屬租戶 ID')->change();
            $table->unsignedBigInteger('shop_id')->nullable()->after('tenant_id')->comment('預設所屬營業點 ID')->change();
            $table->unsignedBigInteger('current_shop_id')->nullable()->after('shop_id')->comment('目前切換操作營業點 ID')->change();
            $table->unsignedBigInteger('warehouse_id')->nullable()->after('current_shop_id')->comment('預設出貨倉庫 ID')->change();

            // 帳號與權限區
            $table->string('name')->after('warehouse_id')->comment('人員姓名／顯示名稱')->change();
            $table->string('email')->after('name')->comment('登入帳號 Email')->change();
            $table->string('role')->default('staff')->after('email')->comment('角色權限（owner/manager/staff/guest）')->change();
            $table->boolean('is_active')->default(true)->after('role')->comment('帳號可用狀態（1:可用允許登入, 0:停用禁止登入）')->change();

            // 個人與聯絡檔案區（依序接在 is_active 之後）
            $table->string('phone', 50)->nullable()->after('is_active')->comment('聯絡電話')->change();
            $table->date('joined_at')->nullable()->after('phone')->comment('入職日期')->change();
            $table->json('contacts')->nullable()->after('joined_at')->comment('社群聯絡資訊（LINE、微信等 JSON）')->change();
            $table->string('photo_path')->nullable()->after('contacts')->comment('人員頭像儲存路徑')->change();

            // 認證與安全區
            $table->timestamp('email_verified_at')->nullable()->after('photo_path')->comment('Email 驗證時間')->change();
            $table->string('password')->after('email_verified_at')->comment('登入密碼（雜湊值）')->change();
            $table->text('two_factor_secret')->nullable()->after('password')->comment('雙重驗證密鑰')->change();
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret')->comment('雙重驗證救援碼')->change();
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes')->comment('雙重驗證啟用確認時間')->change();
            $table->rememberToken()->after('two_factor_confirmed_at')->comment('記住登入狀態 Token')->change();
        });
    }

    /**
     * 回滾遷移：移除新增的 Partner 整合欄位
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $columns = array_filter(
                ['phone', 'joined_at', 'contacts', 'photo_path'],
                fn(string $col) => Schema::hasColumn('users', $col)
            );

            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};