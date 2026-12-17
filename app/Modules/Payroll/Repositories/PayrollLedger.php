<?php

namespace App\Modules\Payroll\Repositories;

use App\Modules\Payroll\Models\PayrollAdjustment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Salary settlement follows the payslip month. Cash totals follow the actual payment date. */
class PayrollLedger
{
    public function posted(string $token): bool
    {
        return DB::table('payroll_payments')->where('token', $token)->exists();
    }

    public function salaryPaid(CarbonImmutable $month, ?int $repId): Collection
    {
        return DB::table('payroll_payments')->where('period', $month->startOfMonth()->toDateString())->where('kind', 'salary')
            ->when($repId, fn ($q) => $q->where('medical_rep_id', $repId))
            ->groupBy('medical_rep_id')->selectRaw('medical_rep_id, SUM(amount) as paid')->pluck('paid', 'medical_rep_id');
    }

    public function adjustment(int $id, CarbonImmutable $month): PayrollAdjustment
    {
        return PayrollAdjustment::where('medical_rep_id', $id)->whereDate('period', $month->startOfMonth())->first()
            ?? new PayrollAdjustment(['medical_rep_id' => $id, 'period' => $month->startOfMonth()]);
    }

    /** Maximum recoverable this month without consuming advances already used on later slips. */
    public function recoverable(int $id, CarbonImmutable $month): float
    {
        $key = $month->format('Y-m');
        $events = [$key => 0];
        foreach (DB::table('payroll_payments')->where('medical_rep_id', $id)->where('kind', 'advance')->get(['period', 'amount']) as $entry) {
            $p = substr($entry->period, 0, 7);
            $events[$p] = ($events[$p] ?? 0) + (int) round($entry->amount * 100);
        }
        foreach (PayrollAdjustment::where('medical_rep_id', $id)->where('recovery', '>', 0)->get(['period', 'recovery']) as $entry) {
            $p = $entry->period->format('Y-m');
            if ($p !== $key) {
                $events[$p] = ($events[$p] ?? 0) - (int) round($entry->recovery * 100);
            }
        }
        ksort($events);
        $balance = 0;
        $limit = PHP_INT_MAX;
        foreach ($events as $p => $amount) {
            $balance += $amount;
            if ($p >= $key) {
                $limit = min($limit, $balance);
            }
        }

        return max(0, $limit) / 100;
    }

    public function statement(int $id, CarbonImmutable $month): array
    {
        $end = $month->endOfMonth()->toDateString();
        $start = $month->startOfMonth()->toDateString();
        $cash = DB::table('payroll_payments')->where('medical_rep_id', $id)->where('paid_on', '<=', $end)
            ->selectRaw("MIN(paid_on) AS first_payment, SUM(amount) AS total,
                SUM(CASE WHEN kind = 'advance' THEN amount ELSE 0 END) AS advances,
                SUM(CASE WHEN paid_on >= ? THEN amount ELSE 0 END) AS ytd", [$month->startOfYear()->toDateString()])->first();
        $fund = DB::table('payroll_adjustments')->where('medical_rep_id', $id)->whereDate('period', '<=', $end)
            ->selectRaw('SUM(recovery) AS recovered,
                SUM(CASE WHEN period < ? THEN employee_pf ELSE 0 END) AS employee_open,
                SUM(CASE WHEN period < ? THEN company_pf ELSE 0 END) AS company_open,
                SUM(employee_pf) AS employee, SUM(company_pf) AS company,
                MIN(CASE WHEN employee_pf IS NOT NULL OR company_pf IS NOT NULL THEN period END) AS first_pf', [$start, $start])->first();
        $payments = DB::table('payroll_payments as p')->join('users as u', 'p.recorded_by', '=', 'u.id')
            ->where('p.medical_rep_id', $id)->where('p.period', $start)->orderBy('p.paid_on')->orderBy('p.id')
            ->get(['p.paid_on', 'p.amount', 'p.method', 'p.reference', 'p.kind', 'u.name as recorder']);

        return compact('cash', 'fund', 'payments');
    }
}
