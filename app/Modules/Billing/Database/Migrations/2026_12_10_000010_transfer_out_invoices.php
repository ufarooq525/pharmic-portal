<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A transfer out (kind = transfer_out) writes off expired, very old or damaged stock. It goes to no
 * distributor or customer, so an invoice's distributor becomes optional. Its comment is kept in `note`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('distributor_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('distributor_id')->nullable(false)->change();
        });
    }
};
