<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A customer belongs to exactly one medical rep, who gets all of its sales and incentive. The 50/50
 * split between two reps is gone: a customer that had two keeps the rep assigned first. share_percent
 * stays (always 100) so the sales, payroll and dashboard queries read it unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        $keep = DB::table('customer_medical_rep')->groupBy('customer_id')->selectRaw('MIN(id) AS id')->pluck('id');
        DB::table('customer_medical_rep')->whereNotIn('id', $keep)->delete();
        DB::table('customer_medical_rep')->update(['share_percent' => 100]);

        Schema::table('customer_medical_rep', function (Blueprint $table) {
            $table->unique('customer_id', 'customer_medical_rep_one_rep');
        });
    }

    public function down(): void
    {
        Schema::table('customer_medical_rep', function (Blueprint $table) {
            $table->dropUnique('customer_medical_rep_one_rep');
        });
    }
};
