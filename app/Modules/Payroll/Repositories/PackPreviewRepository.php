<?php

namespace App\Modules\Payroll\Repositories;

use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Repositories\InvoiceLineRepository;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Repositories\PackRateRepository;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use App\Modules\Sales\Support\DistributorDiscount;
use App\Modules\Sales\Support\MonthLock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** An independent comparison. No part of payroll or month closing reads these estimates. */
class PackPreviewRepository
{
    public function month(CarbonImmutable $month): array
    {
        $month = $month->startOfMonth();
        // Resolved here, not injected: payroll itself reads these lines for per-pack months.
        $current = collect(app(PayrollRepository::class)->month($month))->keyBy(fn ($row) => $row['rep']->id);
        $all = $this->lines($month, $month->endOfMonth(), null);
        $lines = $all->where('units', '!=', 0);
        // A historical rep may no longer be on today's payroll. Keep their sales visible.
        foreach ($lines->whereNotNull('rep_id')->unique('rep_id') as $line) {
            if (! $current->has($line['rep_id'])) {
                $current->put($line['rep_id'], ['rep' => (object) ['name' => $line['rep']], 'incentive' => 0, 'percent_incentive' => 0, 'outside' => true]);
            }
        }
        $eligible = $lines->whereNull('reason');
        $held = $lines->whereNotNull('reason');
        $groups = $eligible->groupBy('rep_id');
        $reps = $current->map(function ($row, $id) use ($groups) {
            $sales = $groups->get($id, collect());
            $proposed = round($sales->sum('amount'), 2);

            // "Current" is the incentive % part; the per-pack part is what this page shows. Payroll pays both added together.
            $percent = $row['percent_incentive'] ?? $row['incentive'];

            return [
                'id' => $id, 'name' => $row['rep']->name, 'outside' => $row['outside'] ?? false,
                'direct' => $sales->where('source', 'Direct')->sum('units'),
                'reported' => $sales->where('source', 'Distributor')->sum('units'),
                'exfp' => round($sales->sum('exfp'), 2),
                'current' => $percent, 'proposed' => $proposed,
                'total' => round($percent + $proposed, 2),
            ];
        });

        $confirmed = Import::whereDate('period', $month)->where('status', ImportStatus::Confirmed)->pluck('distributor_id');
        $missing = Distributor::sendsFiles()->whereNotIn('id', $confirmed)->orderBy('name')->pluck('name');

        return [
            'reps' => $reps, 'lines' => $lines, 'held' => $held,
            'eligible' => $eligible->sum('units'), 'bonus' => $all->sum('bonus'),
            'returns' => -$lines->where('units', '<', 0)->sum('units'),
            'estimated' => $lines->where('estimated', true)->count(),
            'confirmed' => $confirmed->unique()->count(), 'missing' => $missing,
            'closed' => MonthLock::isClosed($month),
            'current' => round($reps->sum('current'), 2), 'proposed' => round($reps->sum('proposed'), 2),
        ];
    }

    /** Read all months together. Keep the original monthly return holds and historical rate dates. */
    public function lines(CarbonImmutable $from, CarbonImmutable $to, ?array $scope, ?int $seller = null, bool $distributorsOnly = false): Collection
    {
        $files = $this->reported($from, $to, $scope, $seller);
        $rows = $distributorsOnly ? $files : $this->direct($from, $to, $scope, $seller)->concat($files);
        $key = fn ($r) => substr($r->period, 0, 7).':'.$r->customer_id.':'.$r->product_id;
        $holds = $rows->where('units', '<', 0)->mapWithKeys(fn ($r) => [$key($r) => true]);
        if ($seller !== null) {
            $rows = $rows->where('rep_id', $seller);
        }
        $legacy = $rows->whereNull('pack_rate');
        $products = $legacy->isEmpty() ? collect() : Product::with('rates')->findMany($legacy->pluck('product_id')->unique()->all())->keyBy('id');
        $defaults = $legacy->isEmpty() ? collect() : DB::table('pack_incentive_defaults')
            ->where('effective_from', '<=', $to->endOfMonth()->toDateString())->orderByDesc('effective_from')->get();
        $reps = DB::table('medical_reps')->pluck('name', 'id');

        return $rows->map(function ($r) use ($products, $defaults, $holds, $key, $reps) {
            $estimated = $r->pack_rate === null;
            $rate = $r->pack_rate;
            if ($estimated) {
                $date = $r->sale_date ? CarbonImmutable::parse($r->sale_date) : CarbonImmutable::parse($r->period)->endOfMonth();
                $rate = $products->get($r->product_id)?->rateOn($date)?->pack_incentive
                    ?? $defaults->first(fn ($d) => substr($d->effective_from, 0, 10) <= $date->toDateString())?->amount
                    ?? PackRateRepository::INITIAL;
            }

            $units = (float) $r->units;
            $reason = match (true) {
                $units < 0 => 'Return without original sale',
                isset($holds[$key($r)]) => 'Matching return to check',
                $r->rep_source === 'review' => 'Rep changed during month',
                ! $r->rep_id => 'No recorded rep',
                (float) (int) $units !== $units => 'Check pack quantity',
                default => null,
            };

            return [
                'month' => substr($r->period, 0, 7), 'date' => $r->sale_date ? substr($r->sale_date, 0, 10) : null, 'customer_id' => $r->customer_id, 'product_id' => $r->product_id,
                'gross' => (float) $r->gross, 'discount' => $r->source === 'Direct' ? (float) $r->discount : DistributorDiscount::amount((float) $r->gross),
                'source' => $r->source, 'reference' => $r->reference, 'customer' => $r->customer,
                'distributor_id' => $r->distributor_id ?? null, 'distributor' => $r->distributor, 'product' => $r->product,
                'rep_id' => $r->rep_id, 'rep' => $reps->get($r->rep_id, 'Unassigned'),
                'units' => $units, 'bonus' => (float) $r->bonus, 'exfp' => round($units * $r->exfp_price, 2),
                'exfp_price' => (float) $r->exfp_price, 'rate' => (float) $rate,
                // The invoice incentive % on the same line (direct invoices only; customer files earn no %).
                'percent_rate' => $r->incentive_rate === null ? null : (float) $r->incentive_rate, 'percent' => round((float) $r->percent_amount, 2),
                'estimated' => $estimated, 'reason' => $reason,
                'amount' => $reason ? 0 : round($units * $rate, 2),
            ];
        });
    }

    /** Cancellation always creates an equal opposite note in the original period. Omit both sides.
     * Only issued direct sales and standalone direct returns remain. Never use duplicate direct sale_lines.
     */
    private function direct(CarbonImmutable $from, CarbonImmutable $to, ?array $scope, ?int $seller): Collection
    {
        return DB::table('invoice_lines as il')->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->join('distributors as d', 'd.id', '=', 'i.distributor_id')
            ->join('customers as c', 'c.id', '=', 'i.customer_id')
            ->where('d.is_direct', true)->where('i.status', InvoiceStatus::Issued->value)
            ->whereIn('i.kind', [InvoiceKind::Invoice->value, InvoiceKind::ReturnInvoice->value])
            ->when($scope !== null, fn ($q) => $q->whereIn('d.id', $scope))
            ->when($seller, fn ($q) => $q->where(fn ($lines) => $lines->whereRaw(InvoiceLineRepository::REP.' = ?', [$seller])->orWhere('il.units', '<', 0)))
            ->where('i.period', '>=', $from->toDateString())->where('i.period', '<', $to->addDay()->toDateString())
            ->when(! $to->isLastOfMonth(), fn ($q) => $q->whereRaw('COALESCE(i.issued_on,i.period) < ?', [$to->addDay()->toDateString()]))

            ->selectRaw("'Direct' as source, i.period, il.value + il.discount_amount AS gross, il.discount_amount AS discount, i.number as reference, i.issued_on as sale_date, i.customer_id, COALESCE(i.bill_to_snapshot,c.name) as customer,
                d.id as distributor_id, d.name as distributor, il.product_id, il.product_name as product, il.units, il.bonus, il.exfp_price,
                il.rep_source, il.pack_incentive as pack_rate, il.incentive_rate, ".InvoiceLineRepository::EARNED.' AS percent_amount, '.InvoiceLineRepository::REP.' AS rep_id')
            ->orderBy('il.id')->get();
    }

    private function reported(CarbonImmutable $from, CarbonImmutable $to, ?array $scope, ?int $seller): Collection
    {
        return DB::table('sale_lines as sl')->join('imports as f', 'f.id', '=', 'sl.import_id')
            ->join('distributors as d', 'd.id', '=', 'sl.distributor_id')
            ->join('customers as c', 'c.id', '=', 'sl.customer_id')->join('products as p', 'p.id', '=', 'sl.product_id')
            ->where('f.status', ImportStatus::Confirmed->value)->where('d.is_direct', false)
            ->whereNull('sl.invoice_id')
            ->when($scope !== null, fn ($q) => $q->whereIn('d.id', $scope))
            ->when($seller, fn ($q) => $q->where(fn ($lines) => $lines->where('sl.credited_rep_id', $seller)->orWhere('sl.units', '<', 0)))
            ->where('sl.period', '>=', $from->toDateString())->where('sl.period', '<', $to->addDay()->toDateString())
            ->selectRaw("'Distributor' as source, sl.period, sl.value_tp AS gross, f.original_name as reference, NULL as sale_date, sl.customer_id, c.name as customer,
                sl.distributor_id, d.name as distributor, sl.product_id, p.name as product, sl.units, sl.bonus_units as bonus,
                sl.exfp_price, sl.rep_source, sl.pack_incentive as pack_rate, NULL as incentive_rate, 0 as percent_amount, sl.credited_rep_id as rep_id")
            ->orderBy('sl.id')->get();
    }
}
