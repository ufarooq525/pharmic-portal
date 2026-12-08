<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Go-live figures: direct customers get an opening balance like distributors already have, and the
 * Accountant may set opening balances and starting stock (the "Opening balances" page).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->decimal('opening_balance', 14, 2)->default(0)->after('phone');
        });

        if ($accountant = DB::table('roles')->where('name', 'Accountant')->value('id')) {
            DB::table('role_permission')->insertOrIgnore(['role_id' => $accountant, 'permission' => 'months.openings']);
        }
    }

    public function down(): void
    {
        DB::table('role_permission')->where('permission', 'months.openings')->delete();
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('opening_balance'));
    }
};
