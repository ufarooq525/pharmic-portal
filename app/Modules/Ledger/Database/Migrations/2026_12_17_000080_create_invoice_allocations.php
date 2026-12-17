<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained();
            $table->foreignId('medical_rep_id')->nullable()->constrained();
            $table->unsignedBigInteger('paisa');
            $table->date('applied_on');
            $table->foreignId('applied_by')->constrained('users');
            $table->timestamp('created_at');
            $table->index(['invoice_id', 'applied_on']);
            $table->index(['payment_id', 'applied_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_allocations');
    }
};
