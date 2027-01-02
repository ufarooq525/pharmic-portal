<?php

namespace App\Modules\Payroll\Repositories;

use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Distribution\Repositories\SalaryRepository;
use App\Modules\Payroll\Models\PayrollAdjustment;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Period;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PayrollRepository
{
    public function __construct(
        private readonly IncentiveRepository $incentives,
        private readonly SalaryRepository $salaries,
        private readonly PayrollLedger $ledger,
    ) {}

    /**
     * Months that have something to pay: invoices, payments or adjustments. Newest first.
     *
     * @return Collection<int, CarbonImmutable>
     */
    public function months(): Collection
    {
        return DB::table('invoices')->where(fn ($q) => $q->whereNotNull('medical_rep_id')
            ->orWhereIn('id', DB::table('invoice_lines')->whereNotNull('credited_rep_id')->select('invoice_id')))->select('period')->distinct()->pluck('period')
            ->merge(DB::table('payroll_payments')->select('period')->distinct()->pluck('period'))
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
        $adjust = PayrollAdjustment::whereDate('period', $period->startOfMonth())
            ->when($repId, fn ($q) => $q->where('medical_rep_id', $repId))->get()->keyBy('medical_rep_id');
        $rates = $this->salaries->rates($period, $repId);
        $paid = $this->ledger->salaryPaid($period, $repId);

        return MedicalRep::with('territory')->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $paid->keys()))
            ->when($repId, fn ($q) => $q->whereKey($repId))->orderBy('name')->get()
            ->map(function (MedicalRep $rep) use ($incentive, $adjust, $rates, $paid) {
                $a = $adjust->get($rep->id);
                $frozen = $a?->frozen_slip;
                $row = $frozen['row'] ?? $this->earnings($rep, (float) $rates->get($rep->id, $rep->base_salary), $incentive->get($rep->id), $a);

                return $this->withStatus($rep, $row, (float) $paid->get($rep->id, 0), $frozen !== null);
            })->all();
    }

    private function earnings(MedicalRep $rep, float $base, ?object $sales, ?PayrollAdjustment $a): array
    {
        $inc = round((float) ($sales?->incentive ?? 0), 2);
        $package = round($base + $inc + $a?->allowance + $a?->expenses + $a?->mobile + $a?->miscellaneous, 2);

        return [
            'profile' => self::profile($rep),
            'sales' => round((float) ($sales?->sales ?? 0), 2),
            'base' => $base, 'incentive' => $inc, 'allowance' => $a?->allowance ?? 0.0,
            // The incentive's parts: the invoice incentive %, from the per-pack start month the per-pack amount, and product target bonuses.
            'percent_incentive' => round((float) ($sales?->percent_incentive ?? $inc), 2), 'pack_incentive' => round((float) ($sales?->pack_incentive ?? 0), 2),
            'target_incentive' => round((float) ($sales?->target_incentive ?? 0), 2),
            'expenses' => $a?->expenses, 'mobile' => $a?->mobile, 'miscellaneous' => $a?->miscellaneous,
            'package' => $package, 'deductions' => $a?->deductions ?? 0.0,
            'recovery' => $a?->recovery, 'employee_pf' => $a?->employee_pf, 'company_pf' => $a?->company_pf,
            'note' => $a?->note,
            'net' => round($package - $a?->deductions - $a?->recovery - $a?->employee_pf, 2),
        ];
    }

    private static function profile(MedicalRep $rep): array
    {
        return $rep->only(['name', 'employee_code', 'designation', 'joined_on']) + ['territory' => $rep->territory->name];
    }

    private function withStatus(MedicalRep $rep, array $row, float $paid, bool $locked): array
    {
        $due = round(max(0, $row['net'] - $paid), 2);
        $status = match (true) {
            ! $row['base'] => 'Set salary',
            $row['net'] < 0 => 'Review',
            $paid <= 0 && ! $due => 'No pay due',
            ! $due => 'Paid',
            $paid > 0 => 'Partly paid',
            default => 'Unpaid',
        };

        return compact('rep', 'paid', 'due', 'status', 'locked') + $row + [
            'profile' => self::profile($rep), 'package' => round($row['net'] + $row['deductions'], 2),
            'expenses' => null, 'mobile' => null, 'miscellaneous' => null, 'employee_pf' => null, 'company_pf' => null, 'recovery' => null,
        ];
    }

    public function freeze(CarbonImmutable $month, array $row): array
    {
        return [
            'row' => array_diff_key($row, array_flip(['rep', 'paid', 'due', 'status', 'locked'])),
            'breakdown' => $this->incentives->byAccount($month, $row['rep']->id),
        ];
    }

    /** One rep's incentive by who was billed, for the payslip. */
    public function breakdown(CarbonImmutable $period, int $repId): array
    {
        if ($frozen = MonthLock::find($period)?->payroll) {
            return array_map(fn ($line) => (object) $line, $frozen['breakdown'][$repId] ?? []);
        }

        $slip = $this->ledger->adjustment($repId, $period)->frozen_slip;

        return $slip ? array_map(fn ($line) => (object) $line, $slip['breakdown']) : $this->incentives->byAccount($period, $repId);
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
        $ids = collect($rows)->pluck('rep.id');
        $closed = MonthLock::find($period)?->payroll;
        if ($closed) {
            $breakdown = $ids->mapWithKeys(fn ($id) => [$id => $closed['breakdown'][$id] ?? []])->all();
        } else {
            $frozen = PayrollAdjustment::whereDate('period', $period->startOfMonth())
                ->whereNotNull('frozen_slip')->get()->keyBy('medical_rep_id');
            $live = $this->incentives->accountsByRep($period, $ids->diff($frozen->keys())->values()->all());
            $breakdown = [];
            foreach ($ids as $id) {
                $breakdown[$id] = $frozen->get($id)?->frozen_slip['breakdown']
                    ?? array_map(fn ($line) => (array) $line, $live[$id]);
            }
        }

        return [
            'rows' => array_map(fn ($r) => ['rep_id' => $r['rep']->id] + array_diff_key($r, ['rep' => true]), $rows),
            'breakdown' => $breakdown,
        ];
    }

    /** A closed month's frozen rows, with today's rep records for names and territories. */
    private function fromSnapshot(array $frozen, ?int $repId): array
    {
        $rows = collect($frozen['rows'] ?? [])->when($repId, fn ($c) => $c->where('rep_id', $repId));
        $reps = MedicalRep::with('territory')->findMany($rows->pluck('rep_id'))->keyBy('id');

        return $rows->filter(fn ($r) => $reps->has($r['rep_id']))
            ->map(fn ($r) => $this->withStatus($reps[$r['rep_id']], array_diff_key($r, ['rep_id' => true]), (float) ($r['paid'] ?? 0), true))->values()->all();
    }
}
