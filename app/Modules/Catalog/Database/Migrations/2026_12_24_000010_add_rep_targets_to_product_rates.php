<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A monthly sales target for medical reps, dated with the product's other rates: a rep who sells
 * target_packs or more of the product in a month earns target_amount once for that month.
 * Both blank = no target.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_rates', function (Blueprint $table) {
            $table->unsignedInteger('target_packs')->nullable();
            $table->decimal('target_amount', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('product_rates', fn (Blueprint $table) => $table->dropColumn(['target_packs', 'target_amount']));
    }
};
