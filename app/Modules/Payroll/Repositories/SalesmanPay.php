<?php

namespace App\Modules\Payroll\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Salesman incentive for a month (SalesmanIncentives) against what has been paid for it. The amount
 * earned is not frozen: a file confirmed late adds to it and the extra shows as due.
 */
class SalesmanPay
{
    public function __construct(private readonly PackPreviewRepository $packs, private readonly SalesmanIncentives $incentives) {}

    /** @return array{rows: Collection, unassigned: float, noRate: float} rows keyed by salesman id */
    public function month(CarbonImmutable $month, ?int $salesmanId = null): array
    {
        $month = $month->startOfMonth();
        $earned = $this->incentives->month($month, $this->packs->month($month)['lines']);
        $paid = DB::table('salesman_payments')->where('period', $month->toDateString())
            ->when($salesmanId, fn ($q) => $q->where('user_id', $salesmanId))
            ->groupBy('user_id')->selectRaw('user_id, SUM(amount) AS paid')->pluck('paid', 'user_id');

        $rows = $earned['rows']->keyBy('id');
        // Paid for a month that now earns nothing (e.g. a later credit note): still listed, as overpaid.
        $names = DB::table('users')->whereIn('id', $paid->keys()->diff($rows->keys()))->pluck('name', 'id');
        foreach ($names as $id => $name) {
            $rows->put($id, ['id' => $id, 'name' => $name, 'direct' => 0, 'reported' => 0, 'no_rate' => 0, 'amount' => 0.0]);
        }
        $rows = $rows->when($salesmanId, fn ($r) => $r->only([$salesmanId]))->map(function ($row) use ($paid) {
            $row['paid'] = round((float) ($paid[$row['id']] ?? 0), 2);
            $row['due'] = round($row['amount'] - $row['paid'], 2);
            $row['status'] = match (true) {
                $row['due'] < 0 => 'Overpaid',
                $row['due'] == 0 => $row['amount'] > 0 ? 'Paid' : 'Nothing due',
                $row['paid'] > 0 => 'Part paid',
                default => 'Unpaid',
            };

            return $row;
        })->sortBy('name');

        return ['rows' => $rows, 'unassigned' => $earned['unassigned'], 'noRate' => $earned['noRate']];
    }

    public function posted(string $token): bool
    {
        return DB::table('salesman_payments')->where('token', $token)->exists();
    }

    public function payments(int $salesmanId, CarbonImmutable $month): Collection
    {
        return DB::table('salesman_payments as p')->join('users as u', 'p.recorded_by', '=', 'u.id')
            ->where('p.user_id', $salesmanId)->where('p.period', $month->startOfMonth()->toDateString())
            ->orderBy('p.paid_on')->orderBy('p.id')
            ->get(['p.paid_on', 'p.amount', 'p.method', 'p.reference', 'u.name as recorder']);
    }
}
