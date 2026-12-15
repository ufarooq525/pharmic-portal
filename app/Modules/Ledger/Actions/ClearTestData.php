<?php

namespace App\Modules\Ledger\Actions;

use App\Modules\Ledger\Support\Account;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Wipes everything entered while testing so go-live starts clean: imports and their files, sales,
 * invoices, payments, stock (receipts, movements, starting stock), payroll adjustments, closed months,
 * opening balances, and every customer (direct customers and the distributors' customers from the files,
 * with their medical reps). Setup stays: products and rates, distributors and their formats, product-name
 * links, medical reps, users, roles and the activity log.
 */
class ClearTestData extends Action
{
    /** Child tables first, so no foreign key is left pointing at a deleted row. */
    private const TABLES = [
        'sale_lines', 'stock_movements', 'invoice_lines', 'payments', 'invoices',
        'stock_receipts', 'import_rows', 'imports', 'payroll_adjustments', 'closed_months',
        // Customers last: invoices, payments and sales that named them are gone by now.
        'customer_medical_rep', 'customers',
    ];

    /** @return array<string, int> rows removed per table */
    public function handle(): array
    {
        $files = array_values(array_filter(array_merge(
            DB::table('imports')->pluck('file_path')->all(),
            DB::table('imports')->pluck('stock_report_path')->all(),
            DB::table('stock_receipts')->pluck('file_path')->all(),
        )));
        $importIds = DB::table('imports')->pluck('id');

        $removed = $this->transaction(function () {
            DB::table('invoices')->update(['credit_note_for_id' => null]);
            $counts = [];
            foreach (self::TABLES as $table) {
                $counts[$table] = DB::table($table)->delete();
            }
            DB::table('distributors')->update(['opening_balance' => 0]);

            return $counts;
        });

        // After the commit: files and caches can't be rolled back, so they go only once the rows have.
        Storage::delete($files);
        foreach ($importIds as $id) {
            Cache::forget("import:{$id}:pages");
        }
        MonthLock::forget();
        Account::forget();

        $this->log('Cleared test data', collect($removed)->filter()->map(fn ($n, $t) => str_replace('_', ' ', $t).': '.$n)->join(', ') ?: 'Nothing to clear.');

        return $removed;
    }
}
