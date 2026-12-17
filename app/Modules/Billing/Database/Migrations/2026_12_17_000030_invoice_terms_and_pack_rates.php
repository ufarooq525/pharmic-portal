<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pack_incentive_defaults', function (Blueprint $table) {
            $table->date('effective_from')->primary();
            $table->decimal('amount', 12, 2);
        });
        Schema::table('product_rates', function (Blueprint $table) {
            $table->decimal('retail_price', 12, 2)->nullable();
            $table->decimal('pack_incentive', 12, 2)->nullable();
        });
        Schema::table('company_settings', function (Blueprint $table) {
            $table->text('warranty_text')->nullable();
            $table->text('invoice_footer')->nullable();
            $table->string('signatory')->nullable();
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->json('print_snapshot')->nullable();
            $table->foreignId('replaces_id')->nullable()->unique()->constrained('invoices')->nullOnDelete();
        });
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->decimal('retail_price', 12, 2)->nullable();
            $table->decimal('pack_incentive', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoice_lines', fn (Blueprint $table) => $table->dropColumn(['retail_price', 'pack_incentive']));
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['replaces_id']);
            $table->dropUnique(['replaces_id']);
            $table->dropColumn(['replaces_id', 'print_snapshot']);
        });
        Schema::table('company_settings', fn (Blueprint $table) => $table->dropColumn(['warranty_text', 'invoice_footer', 'signatory']));
        Schema::table('product_rates', fn (Blueprint $table) => $table->dropColumn(['retail_price', 'pack_incentive']));
        Schema::dropIfExists('pack_incentive_defaults');
    }
};
