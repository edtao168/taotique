<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            // 新增供應商預設付款方式（對應 config('business.purchase_methods') 的 key）
            $table->string('default_payment_method', 50)
                ->nullable()
                ->after('phone')
                ->comment('預設付款方式');
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('default_payment_method');
        });
    }
};