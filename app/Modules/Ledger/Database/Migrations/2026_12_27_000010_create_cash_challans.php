<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A salesman hands in the cash they collected; the office marks the challan received.
        Schema::create('cash_challans', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('collected_by')->constrained('users');
            $table->date('challan_date');
            $table->decimal('amount', 14, 2);
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('received_by')->nullable()->constrained('users');
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
            $table->index(['collected_by', 'challan_date']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('cash_challan_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('cash_challan_id'));
        Schema::dropIfExists('cash_challans');
    }
};
