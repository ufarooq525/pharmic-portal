<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['distributors', 'customers'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->json('ledger_categories')->nullable();
                $table->boolean('ledger_active')->default(true);
            });
        }
    }

    public function down(): void
    {
        foreach (['customers', 'distributors'] as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->dropColumn(['ledger_categories', 'ledger_active']));
        }
    }
};
