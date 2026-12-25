<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock is kept by batch: a receipt line names its batch and expiry, and an invoice line takes its units out
 * of a batch. Movements from before (and starting stock) have no batch.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('batch_number', 50)->nullable()->after('units');
            $table->date('expiry_date')->nullable()->after('batch_number');
            $table->index(['product_id', 'batch_number']);
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['product_id', 'batch_number']);
            $table->dropColumn(['batch_number', 'expiry_date']);
        });
    }
};
