<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('distributor_openings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('distributor_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->date('period');
            $table->decimal('packs', 14, 2);
            $table->timestamps();
            $table->unique(['distributor_id', 'period', 'product_id'], 'distributor_opening_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('distributor_openings');
    }
};
