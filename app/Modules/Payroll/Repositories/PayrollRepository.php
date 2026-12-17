<?php

namespace App\Modules\Payroll\Repositories;

use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Payroll\Models\PayrollAdjustment;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Period;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pay for a month: base salary + incentive earned on the month's invoices that name the rep (see
 * IncentiveRepository) + allowance − deductions. Distributors' monthly files do not count.
 */
class PayrollRepository
{
    public function __construct(private readonly IncentiveRepository $incentives) {}

    /**
     * Months that have something to pay: invoices or an adjustment. Newest first.
     *
     * @return Collection<int, CarbonImmutable>
     */
    public function months(): Collection
    {
        return DB::table('invoices')->where(fn ($q) => $q->whereNotNull('medical_rep_id')
            ->orWhereIn('id', DB::table('invoice_lines')->whereNotNull('credited_rep_id')->select('invoice_id')))->select('period')->distinct()->pluck('period')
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

        $incentive = $this->incentives->byRep($period, ['rep' => $repId]);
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

    /** One rep's incentive by who was billed, for the payslip. */
    public function breakdown(CarbonImmutable $period, int $repId): array
    {
        if ($frozen = MonthLock::find($period)?->payroll) {
            return array_map(fn ($line) => (object) $line, $frozen['breakdown'][$repId] ?? []);
        }

        return $this->incentives->byAccount($period, $repId);
    }

    /** A rep's own customers with this month's units and sales from the distributors' files (statistics only). */
    public function territoryCustomers(CarbonImmutable $period, int $repId)
    {
        return DB::table('customers')
            ->leftJoin('customer_medical_rep as cmr', 'customers.id', '=', 'cmr.customer_id')
            ->join('distributors', 'distributors.id', '=', 'customers.distributor_id')
            ->leftJoin('sale_lines', fn ($j) => $j->on('sale_lines.customer_id', '=', 'customers.id')
                ->whereBetween('sale_lines.period', [Period::start($period), Period::end($period)])
                ->whereRaw('(CASE WHEN sale_lines.rep_source IS NULL THEN cmr.medical_rep_id ELSE sale_lines.credited_rep_id END) = ?', [$repId]))
            ->where(fn ($q) => $q->where('cmr.medical_rep_id', $repId)->orWhereNotNull('sale_lines.id'))
            ->groupBy('customers.id', 'customers.name', 'customers.area', 'distributors.name')
            ->orderByRaw('COALESCE(SUM(sale_lines.value_exfp), 0) DESC')
            ->selectRaw('customers.name, customers.area, distributors.name AS distributor,
                COALESCE(SUM(sale_lines.units), 0) AS units, COALESCE(SUM(sale_lines.bonus_units), 0) AS bonus,
                COALESCE(SUM(sale_lines.value_exfp), 0) AS sales')
            ->get();
    }

    /**
     * Why a month can show no incentive: nothing invoiced yet, or invoices with no medical rep chosen.
     *
     * @return array{monthSales: float, noRepSales: float, noRepInvoices: int}
     */
    public function coverage(CarbonImmutable $period): array
    {
        $none = $this->incentives->unassigned($period);

        return [
            'monthSales' => (float) $this->incentives->total($period)->sales,
            'noRepSales' => (float) $none->sales,
            'noRepInvoices' => (int) $none->invoices,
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
