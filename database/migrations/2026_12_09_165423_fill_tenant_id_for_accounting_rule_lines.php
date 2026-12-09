<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 將 accounting_rule_lines 的 tenant_id 補齊為對應父表 accounting_rules 的 tenant_id
        DB::table('accounting_rule_lines')
            ->whereNull('tenant_id')
            ->update([
                'tenant_id' => DB::raw('(SELECT tenant_id FROM accounting_rules WHERE accounting_rules.id = accounting_rule_lines.accounting_rule_id)')
            ]);
    }

    public function down(): void
    {
        // 回滾時不需要做任何事，因為這只是資料修復
    }
};