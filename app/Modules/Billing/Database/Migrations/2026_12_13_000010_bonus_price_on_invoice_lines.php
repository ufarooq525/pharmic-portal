<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bonus units go out free by default; a price per bonus unit can be entered instead. A line with no
 * units and only bonus is a bonus item on its own (any product). The line's value is then
 * units × trade price + bonus × bonus price.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->decimal('bonus_price', 12, 2)->default(0)->after('bonus');
        });
    }

    public function down(): void
    {
        Schema::table('invoice_lines', fn (Blueprint $t) => $t->dropColumn('bonus_price'));
    }
};
