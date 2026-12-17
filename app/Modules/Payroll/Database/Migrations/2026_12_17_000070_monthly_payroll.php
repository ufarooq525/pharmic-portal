<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medical_reps', function (Blueprint $table) {
            $table->string('employee_code', 40)->nullable()->unique();
            $table->string('designation', 80)->nullable();
            $table->date('joined_on')->nullable();
        });

        Schema::create('rep_salaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medical_rep_id')->constrained();
            $table->date('effective_from');
            $table->decimal('gross', 12, 2);
            $table->timestamps();
            $table->unique(['medical_rep_id', 'effective_from']);
        });

        Schema::table('payroll_adjustments', function (Blueprint $table) {
            foreach (['expenses', 'mobile', 'miscellaneous', 'employee_pf', 'company_pf', 'recovery'] as $field) {
                $table->decimal($field, 12, 2)->nullable();
            }
            $table->json('frozen_slip')->nullable();
        });

        Schema::create('payroll_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medical_rep_id')->constrained();
            $table->date('period');
            $table->string('kind', 12);
            $table->date('paid_on');
            $table->decimal('amount', 14, 2);
            $table->string('method', 20);
            $table->string('reference', 120)->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->uuid('token')->unique();
            $table->timestamps();
            $table->index(['medical_rep_id', 'paid_on']);
            $table->index(['period', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_payments');
        Schema::table('payroll_adjustments', fn (Blueprint $table) => $table->dropColumn(['expenses', 'mobile', 'miscellaneous', 'employee_pf', 'company_pf', 'recovery', 'frozen_slip']));
        Schema::dropIfExists('rep_salaries');
        Schema::table('medical_reps', function (Blueprint $table) {
            $table->dropUnique(['employee_code']);
            $table->dropColumn(['employee_code', 'designation', 'joined_on']);
        });
    }
};
