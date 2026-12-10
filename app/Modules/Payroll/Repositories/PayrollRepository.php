<?php

namespace App\Modules\Payroll\Repositories;

use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Payroll\Models\PayrollAdjustment;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Period;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Pay for a month: base salary + incentive earned on confirmed sales to the rep's customers (split
 * by each customer's share, always 100% now that a customer has one rep) + allowance − deductions.
 */
class PayrollRepository
{
    /**
     * Months that have something to pay: confirmed sales or an adjustment. Newest first.
     *
     * @return \Illuminate\Support\Collection<int, CarbonImmutable>
     */
    public function months(): \Illuminate\Support\Collection
    {
        return DB::table('sale_lines')->select('period')->distinct()->pluck('period')
            ->merge(PayrollAdjustment::query()->select('period')->distinct()->pluck('period'))
            ->map(fn ($p) => CarbonImmutable::parse($p)->startOfMonth())
            ->unique(fn (CarbonImmutable $p) => $p->format('Y-m'))
            ->sortByDesc(fn (CarbonImmutable $p) => $p->format('Y-m'))
            ->values();
    }

    /** @return list<array<string, mixed>> */
    public function month(CarbonImmutable $period, ?int $repId = null): array
    {
        if ($frozen = MonthLock::find($period)?->payroll) {
            return $this->fromSnapshot($frozen, $repId);
        }

        $incentive = $this->incentiveQuery($period)->when($repId, fn ($q) => $q->where('cmr.medical_rep_id', $repId))
            ->groupBy('cmr.medical_rep_id')
            ->selectRaw('cmr.medical_rep_id, SUM(sale_lines.incentive * cmr.share_percent / 100) AS incentive, SUM(sale_lines.value_exfp * cmr.share_percent / 100) AS sales')
            ->get()->keyBy('medical_rep_id');
        $adjust = PayrollAdjustment::whereDate('period', $period->startOfMonth())->get()->keyBy('medical_rep_id');

        return MedicalRep::with('territory')->where('is_active', true)->when($repId, fn ($q) => $q->whereKey($repId))->orderBy('name')->get()
            ->map(function (MedicalRep $rep) use ($incentive, $adjust) {
                $inc = round((float) ($incentive[$rep->id]->incentive ?? 0), 2);
                $a = $adjust->get($rep->id);

                return [
                    'rep' => $rep,
                    'sales' => round((float) ($incentive[$rep->id]->sales ?? 0), 2),
                    'base' => $rep->base_salary,
                    'incentive' => $inc,
                    'allowance' => $a?->allowance ?? 0.0,
                    'deductions' => $a?->deductions ?? 0.0,
                    'note' => $a?->note,
                    'net' => round($rep->base_salary + $inc + ($a?->allowance ?? 0) - ($a?->deductions ?? 0), 2),
                ];
            })->all();
    }

    /** Incentive by customer and product for one rep's payslip. */
    public function breakdown(CarbonImmutable $period, int $repId): array
    {
        if ($frozen = MonthLock::find($period)?->payroll) {
            return array_map(fn ($line) => (object) $line, $frozen['breakdown'][$repId] ?? []);
        }

        return $this->incentiveQuery($period)->where('cmr.medical_rep_id', $repId)
            ->join('customers', 'customers.id', '=', 'sale_lines.customer_id')
            ->groupBy('customers.id', 'customers.name', 'customers.area', 'cmr.share_percent')
            ->orderByRaw('SUM(sale_lines.incentive) DESC')
            ->selectRaw('customers.name, customers.area, cmr.share_percent, SUM(sale_lines.units) AS units,
                SUM(sale_lines.value_exfp * cmr.share_percent / 100) AS sales, SUM(sale_lines.incentive * cmr.share_percent / 100) AS incentive')
            ->get()->all();
    }

    private function incentiveQuery(CarbonImmutable $period)
    {
        return DB::table('sale_lines')
            ->join('customer_medical_rep as cmr', 'cmr.customer_id', '=', 'sale_lines.customer_id')
            ->whereBetween('sale_lines.period', [Period::start($period), Period::end($period)]);
    }

    /** A rep's own customers with this month's units, sales and incentive at the rep's share. */
    public function territoryCustomers(CarbonImmutable $period, int $repId)
    {
        return DB::table('customer_medical_rep as cmr')
            ->join('customers', 'customers.id', '=', 'cmr.customer_id')
            ->join('distributors', 'distributors.id', '=', 'customers.distributor_id')
            ->leftJoin('sale_lines', fn ($j) => $j->on('sale_lines.customer_id', '=', 'customers.id')
                ->whereBetween('sale_lines.period', [Period::start($period), Period::end($period)]))
            ->where('cmr.medical_rep_id', $repId)
            ->groupBy('customers.id', 'customers.name', 'customers.area', 'distributors.name', 'cmr.share_percent')
            ->orderByRaw('COALESCE(SUM(sale_lines.value_exfp), 0) DESC')
            ->selectRaw('customers.name, customers.area, distributors.name AS distributor, cmr.share_percent,
                COALESCE(SUM(sale_lines.units), 0) AS units, COALESCE(SUM(sale_lines.bonus_units), 0) AS bonus,
                COALESCE(SUM(sale_lines.value_exfp * cmr.share_percent / 100), 0) AS sales,
                COALESCE(SUM(sale_lines.incentive * cmr.share_percent / 100), 0) AS incentive')
            ->get();
    }

    /**
     * Why a month can show no incentive: no confirmed sales at all, or sales whose customers have no rep yet.
     * @return array{monthSales: float, noRepSales: float, noRepCustomers: int}
     */
    public function coverage(CarbonImmutable $period): array
    {
        $noRep = SaleLine::whereDate('period', $period)->whereDoesntHave('customer.medicalReps');

        return [
            'monthSales' => (float) SaleLine::whereDate('period', $period)->sum('value_exfp'),
            'noRepSales' => (float) (clone $noRep)->sum('value_exfp'),
            'noRepCustomers' => (clone $noRep)->distinct()->count('customer_id'),
        ];
    }

    /**
     * Payroll as it stands now, to keep with a month when it is closed: every rep's row and payslip lines.
     *
     * @return array{rows: list<array<string, mixed>>, breakdown: array<int, list<array<string, mixed>>>}
     */
    public function snapshot(CarbonImmutable $period): array
    {
        $rows = $this->month($period);

        return [
            'rows' => array_map(fn ($r) => ['rep_id' => $r['rep']->id] + array_diff_key($r, ['rep' => true]), $rows),
            'breakdown' => collect($rows)->mapWithKeys(fn ($r) => [$r['rep']->id => array_map(fn ($l) => (array) $l, $this->breakdown($period, $r['rep']->id))])->all(),
        ];
    }

    /** A closed month's frozen rows, with today's rep records for names and territories. */
    private function fromSnapshot(array $frozen, ?int $repId): array
    {
        $rows = collect($frozen['rows'] ?? [])->when($repId, fn ($c) => $c->where('rep_id', $repId));
        $reps = MedicalRep::with('territory')->findMany($rows->pluck('rep_id'))->keyBy('id');

        return $rows->filter(fn ($r) => $reps->has($r['rep_id']))
            ->map(fn ($r) => ['rep' => $reps[$r['rep_id']]] + array_diff_key($r, ['rep_id' => true]))->values()->all();
    }
}
