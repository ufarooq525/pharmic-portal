<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The first month payroll pays the per-pack incentive (direct invoices and distributor customer-wise files).
 * Blank keeps the invoice percentage, as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', fn (Blueprint $table) => $table->date('pack_incentive_from')->nullable());
    }

    public function down(): void
    {
        Schema::table('company_settings', fn (Blueprint $table) => $table->dropColumn('pack_incentive_from'));
    }
};
