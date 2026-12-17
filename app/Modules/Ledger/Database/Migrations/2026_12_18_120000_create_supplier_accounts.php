<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->date('opening_on')->nullable();
            $table->decimal('opening_balance', 16, 2)->default(0);
            $table->timestamps();
        });
        Schema::table('stock_receipts', function (Blueprint $table) {
            $table->foreignId('supplier_account_id')->nullable()->constrained();
        });
        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_account_id')->constrained();
            $table->date('paid_on');
            $table->decimal('amount', 16, 2);
            $table->string('reference', 100)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');
        Schema::table('stock_receipts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_account_id');
        });
        Schema::dropIfExists('supplier_accounts');
    }
};
