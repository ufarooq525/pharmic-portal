<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payments of the salesman per-pack incentive, one row per payment. A salesman is a user with the
 * Salesman role; medical rep payroll (payroll_payments) is left as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salesman_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->date('period');
            $table->date('paid_on');
            $table->decimal('amount', 14, 2);
            $table->string('method', 20);
            $table->string('reference', 120)->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->uuid('token')->unique();
            $table->timestamps();
            $table->index(['user_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salesman_payments');
    }
};
