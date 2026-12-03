<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journals', function (Blueprint $table) {
            // 幣別與匯率
            $table->string('currency', 3)->default('TWD')->after('shop_id');
            $table->decimal('exchange_rate', 16, 4)->default(1.0000)->after('currency');

            // 會計期間與狀態
            $table->string('period', 7)->nullable()->after('entry_date');
            $table->enum('status', ['draft', 'cancelled', 'posted', 'closed'])
                ->default('draft')
                ->after('description');

            // 更正機制
            $table->foreignId('corrects_journal_id')
                ->nullable()
                ->constrained('journals')
                ->after('reference_id');

            $table->text('correction_reason')->nullable()->after('corrects_journal_id');

            // 索引
            $table->index(['shop_id', 'status', 'period'], 'idx_journals_shop_status_period');
            $table->index('corrects_journal_id', 'idx_journals_corrects');
        });
    }

    public function down(): void
    {
        Schema::table('journals', function (Blueprint $table) {
            $table->dropForeign(['corrects_journal_id']);
            $table->dropIndex('idx_journals_shop_status_period');
            $table->dropIndex('idx_journals_corrects');

            $table->dropColumn([
                'currency',
                'exchange_rate',
                'period',
                'status',
                'corrects_journal_id',
                'correction_reason',
            ]);
        });
    }
};