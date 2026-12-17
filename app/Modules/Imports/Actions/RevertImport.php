<?php

namespace App\Modules\Imports\Actions;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Models\StockMovement;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class RevertImport extends Action
{
    /**
     * Undo a confirmed import cleanly, all or nothing:
     *  - its sale lines are removed (invoices are separate documents and are not touched; stock moves with invoices);
     *  - customers this file added, that have no other sales, invoices, corrections or rep, leave the register again;
     *  - every other customer's "last seen" month is worked out again from their remaining sales.
     * The import goes back to review, so it can be fixed and confirmed again, or discarded.
     *
     * @return array{lines: int, units: float, invoices: list<string>, customers: int}
     */
    public function handle(Import $import, ?User $user = null, bool $log = true): array
    {
        MonthLock::assertOpen($import->period, 'its files');
        $done = DB::transaction(function () use ($import) {
            $period = CarbonImmutable::parse($import->period);
            $customerIds = SaleLine::where('import_id', $import->id)->distinct()->pluck('customer_id');
            $units = (float) SaleLine::where('import_id', $import->id)->sum('units');
            $lines = SaleLine::where('import_id', $import->id)->delete();
            // Files confirmed before stock moved with invoices still have their movements: take those out too.
            StockMovement::where('import_id', $import->id)->delete();
            $cancelled = [];

            // Two grouped queries for all the file's customers, not two per customer.
            $lastSales = SaleLine::whereIn('customer_id', $customerIds)->groupBy('customer_id')->selectRaw('customer_id, MAX(period) AS last')->pluck('last', 'customer_id');
            $invoiced = Invoice::whereIn('customer_id', $customerIds)->distinct()->pluck('customer_id')->flip();
            // Keep work done on a customer even if this was the only file and it is replaced.
            $renamed = DB::table('customer_name_history')->whereIn('customer_id', $customerIds)->pluck('customer_id')->flip();
            $withRep = DB::table('customer_medical_rep')->whereIn('customer_id', $customerIds)->select('customer_id')
                ->union(DB::table('customer_product_reps')->whereIn('customer_id', $customerIds)->select('customer_id'))
                ->pluck('customer_id')->flip();

            $removed = 0;
            foreach (Customer::whereIn('id', $customerIds)->get() as $customer) {
                $lastSale = $lastSales[$customer->id] ?? null;
                if ($lastSale === null && $customer->first_seen->isSameMonth($period) && ! $invoiced->has($customer->id) && ! $withRep->has($customer->id) && ! $renamed->has($customer->id)) {
                    $customer->delete();
                    $removed++;
                } else {
                    $customer->update(['last_seen' => $lastSale ? CarbonImmutable::parse($lastSale) : $customer->first_seen]);
                }
            }

            $import->update(['status' => ImportStatus::NeedsReview, 'confirmed_by' => null, 'confirmed_at' => null]);

            return ['lines' => $lines, 'units' => $units, 'invoices' => $cancelled, 'customers' => $removed];
        });

        if ($log) {
            $this->log('Reverted import', "{$import->distributor->name}, {$import->period->format('F Y')}: ".fmt_num($done['lines']).' sale lines ('.fmt_num($done['units']).' units) taken out');
        }

        return $done;
    }
}
