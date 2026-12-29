<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payments')) {
            throw new RuntimeException('F16 requires the payments table from F8. Run the earlier payment migration first.');
        }
        if (! Schema::hasColumn('payments', 'amount') || ! Schema::hasColumn('payments', 'commission') || ! Schema::hasColumn('payments', 'settled_at')) {
            throw new RuntimeException('F16 requires payments.amount, payments.commission and payments.settled_at from F8.');
        }

        Schema::table('payments', function (Blueprint $table) {
            if (! Schema::hasColumn('payments', 'f16_earning_state')) {
                $table->string('f16_earning_state', 20)->nullable();
            }
            if (! Schema::hasColumn('payments', 'f16_earning_credited_at')) {
                $table->timestamp('f16_earning_credited_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('payments')) return;

        Schema::table('payments', function (Blueprint $table) {
            $columns = [];
            if (Schema::hasColumn('payments', 'f16_earning_state')) $columns[] = 'f16_earning_state';
            if (Schema::hasColumn('payments', 'f16_earning_credited_at')) $columns[] = 'f16_earning_credited_at';
            if ($columns) $table->dropColumn($columns);
        });
    }
};
