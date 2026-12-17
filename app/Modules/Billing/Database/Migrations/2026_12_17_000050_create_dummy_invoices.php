<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dummy_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number')->nullable()->unique();
            $table->date('issued_on')->index();
            $table->unsignedBigInteger('distributor_id');
            $table->index(['distributor_id', 'issued_on']);
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('bill_to', 512);
            $table->unsignedBigInteger('issued_by');
            $table->string('reference', 100)->nullable();
            $table->string('note')->nullable();
            $table->decimal('discount_percent', 5, 2);
            $table->decimal('total', 20, 2);
            $table->json('items');
            $table->json('print_snapshot');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dummy_invoices');
    }
};
