<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Months that are closed: once the owner (or someone with "Close and reopen months") closes a month,
 * nothing that changes its figures can be saved until it is reopened. Reopening deletes the row;
 * both are kept in the activity log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('closed_months', function (Blueprint $table) {
            $table->id();
            $table->date('period')->unique();                    // first day of the month
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at');
            $table->string('note', 255)->nullable();
            // Payroll as it stood at closing (rows and each rep's payslip lines): rep assignments are
            // worked out live, so without this a later reassignment would change a closed month's pay.
            $table->json('payroll')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('closed_months');
    }
};
