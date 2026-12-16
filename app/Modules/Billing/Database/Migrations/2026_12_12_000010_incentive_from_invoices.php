<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Medical rep incentive now comes from the company's own invoices, not from distributors' monthly files
 * (those are statistics only). Each invoice names the medical rep it counts for, and each line keeps the
 * incentive it earns (Ex-FP value × the product's incentive % on the invoice date; negative on a return
 * invoice or credit note, so a cancelled invoice nets to nothing).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('medical_rep_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
            $table->index(['period', 'medical_rep_id']);
        });

        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->decimal('incentive', 14, 2)->default(0)->after('incentive_rate');
        });

        DB::table('invoice_lines')->update(['incentive' => DB::raw('ROUND(units * exfp_price * incentive_rate / 100, 2)')]);

        // Invoices already issued to a direct customer count for that customer's medical rep.
        DB::table('invoices')->whereNotNull('customer_id')->update([
            'medical_rep_id' => DB::raw('(SELECT cmr.medical_rep_id FROM customer_medical_rep cmr WHERE cmr.customer_id = invoices.customer_id LIMIT 1)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('invoice_lines', fn (Blueprint $t) => $t->dropColumn('incentive'));
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropIndex(['period', 'medical_rep_id']);
            $t->dropConstrainedForeignId('medical_rep_id');
        });
    }
};
