<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Invoices are now issued by hand when goods leave: to a distributor (they then sell on) or to one of
 * the company's own direct customers. From here on:
 *  - stock goes down (and a return brings it back) when an invoice is issued, not when a distributor's
 *    monthly file is confirmed; the monthly file still drives customers, reports, bonus and incentive;
 *  - the ledger is invoices, return invoices and credit notes against payments;
 *  - direct customers belong to a built-in "Direct sales" account, each with their own ledger, and their
 *    invoices post sale lines so reports and rep incentive include them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('distributors', function (Blueprint $table) {
            $table->boolean('is_direct')->default(false)->after('name');   // the company's own "Direct sales" account
        });
        DB::table('distributors')->insert([
            'name' => 'Direct sales', 'city' => 'Own customers', 'is_direct' => true, 'bonus_source' => 'scheme',
            'format_notes' => 'The company’s own customers, invoiced directly. No monthly file.', 'opening_balance' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::table('invoices', function (Blueprint $table) {
            $table->date('issued_on')->nullable()->after('period');         // the invoice date (period is its month)
            $table->string('reference', 100)->nullable()->after('issued_on'); // e.g. delivery challan or order number
            $table->string('note', 255)->nullable()->after('reference');
        });
        DB::table('invoices')->update(['issued_on' => DB::raw('period')]);

        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->decimal('incentive_rate', 5, 2)->default(0);
            $table->decimal('exfp_price', 12, 2)->default(0);
            $table->decimal('cost_price', 12, 2)->default(0);
        });

        // Direct customers' sales come from their invoices, not from an import.
        Schema::table('sale_lines', function (Blueprint $table) {
            $table->foreignId('import_id')->nullable()->change();
            $table->foreignId('invoice_id')->nullable()->after('import_id')->constrained()->cascadeOnDelete();
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('invoice_id')->nullable()->after('import_id')->constrained()->cascadeOnDelete();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->after('area');   // for sending a direct customer their invoice
        });

        // A direct customer's payment names the customer; a distributor's names only the distributor.
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('distributor_id')->constrained()->nullOnDelete();
        });

        // Accounts (who issues invoices) may also add direct customers.
        if ($accounts = DB::table('roles')->where('name', 'Accounts')->value('id')) {
            DB::table('role_permission')->insertOrIgnore(['role_id' => $accounts, 'permission' => 'customers.add']);
        }

        // Confirmed monthly files no longer move stock: take out what they moved, so stock isn't counted
        // twice once invoices are issued. (The figures were test data while the portal was being set up.)
        DB::table('stock_movements')->whereNotNull('import_id')->delete();
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $t) => $t->dropConstrainedForeignId('customer_id'));
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('phone'));
        Schema::table('stock_movements', fn (Blueprint $t) => $t->dropConstrainedForeignId('invoice_id'));
        Schema::table('sale_lines', fn (Blueprint $t) => $t->dropConstrainedForeignId('invoice_id'));
        Schema::table('invoice_lines', fn (Blueprint $t) => $t->dropColumn(['incentive_rate', 'exfp_price', 'cost_price']));
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn(['issued_on', 'reference', 'note']));
        DB::table('distributors')->where('is_direct', true)->delete();
        Schema::table('distributors', fn (Blueprint $t) => $t->dropColumn('is_direct'));
    }
};
