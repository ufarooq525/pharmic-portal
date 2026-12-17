<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_product_reps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->date('starts_on');
            // Null restores the normal invoice/customer fallback from this date.
            $table->foreignId('medical_rep_id')->nullable()->constrained();
            $table->foreignId('assigned_by')->constrained('users');
            $table->timestamps();
            $table->unique(['customer_id', 'product_id', 'starts_on'], 'one_product_rep_per_day');
        });

        foreach (['invoice_lines', 'sale_lines'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('credited_rep_id')->nullable()->constrained('medical_reps');
                // Null identifies legacy lines. A deliberately unassigned line has a source.
                $table->string('rep_source', 16)->nullable();
            });
        }
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('collected_by')->nullable()->constrained('users');
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('collected_by'));
        foreach (['invoice_lines', 'sale_lines'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('credited_rep_id');
                $table->dropColumn('rep_source');
            });
        }
        Schema::dropIfExists('customer_product_reps');
    }
};
