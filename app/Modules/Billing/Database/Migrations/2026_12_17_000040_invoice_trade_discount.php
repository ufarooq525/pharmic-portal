<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
        });
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->decimal('discount_amount', 14, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('invoice_lines', fn (Blueprint $table) => $table->dropColumn('discount_amount'));
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn(['discount_percent', 'discount_amount']));
    }
};
