<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each line's own TP discount. The invoice's % stays as the value that filled the lines.
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->decimal('discount_percent', 5, 2)->default(0);
        });
        // Earlier invoices had one % for every line.
        DB::table('invoice_lines')->update([
            'discount_percent' => DB::raw('(SELECT invoices.discount_percent FROM invoices WHERE invoices.id = invoice_lines.invoice_id)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('invoice_lines', fn (Blueprint $table) => $table->dropColumn('discount_percent'));
    }
};
