<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The salesman credited for a customer's product from a date. Null ends the assignment.
        Schema::create('customer_product_salesmen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->date('starts_on');
            $table->foreignId('user_id')->nullable()->constrained();
            $table->foreignId('assigned_by')->constrained('users');
            $table->timestamps();
            $table->unique(['customer_id', 'product_id', 'starts_on'], 'one_product_salesman_per_day');
        });

        // Dated with the product's other rates. Null means the salesman earns nothing on it.
        Schema::table('product_rates', function (Blueprint $table) {
            $table->decimal('salesman_per_pack', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('product_rates', fn (Blueprint $table) => $table->dropColumn('salesman_per_pack'));
        Schema::dropIfExists('customer_product_salesmen');
    }
};
