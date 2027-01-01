<?php

namespace App\Modules\Ledger\Repositories;

use App\Models\User;
use App\Modules\Ledger\Enums\PaymentMethod;
use App\Modules\Ledger\Enums\PaymentType;
use App\Modules\Ledger\Models\CashChallan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cash in a salesman's hands: the cash payments they collected (bank and cheque never pass through
 * them), less the challans the office has marked received.
 */
class SalesmanCash
{
    /** Cash payments with a collector. */
    public static function cash(): Builder
    {
        return DB::table('payments as p')->where('p.type', PaymentType::Payment->value)
            ->where('p.method', PaymentMethod::Cash->value)->whereNotNull('p.collected_by');
    }

    /** Per salesman: cash collected, on open challans, received, and still in hand. */
    public function summary(?int $only = null): Collection
    {
        $rows = self::cash()->leftJoin('cash_challans as c', 'c.id', '=', 'p.cash_challan_id')
            ->join('users as u', 'u.id', '=', 'p.collected_by')
            ->when($only, fn ($q) => $q->where('p.collected_by', $only))
            ->groupBy('p.collected_by', 'u.name')->orderBy('u.name')
            ->selectRaw('p.collected_by AS id, u.name, SUM(p.amount) AS collected,
                SUM(CASE WHEN c.id IS NULL THEN p.amount ELSE 0 END) AS loose,
                SUM(CASE WHEN c.id IS NOT NULL AND c.received_at IS NULL THEN p.amount ELSE 0 END) AS open,
                SUM(CASE WHEN c.received_at IS NOT NULL THEN p.amount ELSE 0 END) AS received')
            ->get();

        return $rows->map(fn ($r) => (object) [
            'id' => (int) $r->id, 'name' => $r->name, 'collected' => round((float) $r->collected, 2),
            'loose' => round((float) $r->loose, 2), 'open' => round((float) $r->open, 2), 'received' => round((float) $r->received, 2),
            'in_hand' => round((float) $r->loose + (float) $r->open, 2),
        ]);
    }

    /**
     * The salesman's cash ledger between two days: cash collected adds, a challan received clears it.
     *
     * @return array{opening: float, rows: Collection, closing: float}
     */
    public function ledger(User $salesman, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $end = $to->addDay()->toDateString();
        $payments = self::cash()->where('p.collected_by', $salesman->id)
            ->leftJoin('cash_challans as c', 'c.id', '=', 'p.cash_challan_id')
            ->leftJoin('customers as cu', 'cu.id', '=', 'p.customer_id')
            ->leftJoin('distributors as d', 'd.id', '=', 'p.distributor_id');
        $received = DB::table('cash_challans')->where('collected_by', $salesman->id)->whereNotNull('received_at');

        $opening = (float) (clone $payments)->where('p.paid_on', '<', $from->toDateString())->sum('p.amount')
            - (float) (clone $received)->where('received_at', '<', $from->toDateString())->sum('amount');

        $in = (clone $payments)->where('p.paid_on', '>=', $from->toDateString())->where('p.paid_on', '<', $end)
            ->orderBy('p.paid_on')->orderBy('p.id')
            ->get(['p.id', 'p.paid_on', 'p.amount', 'p.reference', 'c.number AS challan', 'cu.name AS customer', 'd.name AS distributor'])
            ->map(fn ($p) => (object) ['date' => substr($p->paid_on, 0, 10), 'order' => 0, 'what' => 'Collected from '.($p->customer ?? $p->distributor),
                'detail' => trim(($p->reference ? 'Ref '.$p->reference : '').($p->challan ? ' · on '.$p->challan : ' · not on a challan yet'), ' ·'),
                'in' => (float) $p->amount, 'out' => 0.0]);
        $out = (clone $received)->where('received_at', '>=', $from->toDateString())->where('received_at', '<', $end)
            ->leftJoin('users as r', 'r.id', '=', 'cash_challans.received_by')
            ->get(['cash_challans.number', 'cash_challans.amount', 'cash_challans.received_at', 'r.name AS receiver'])
            ->map(fn ($c) => (object) ['date' => substr($c->received_at, 0, 10), 'order' => 1, 'what' => 'Challan '.$c->number.' received',
                'detail' => 'by '.($c->receiver ?? 'office'), 'in' => 0.0, 'out' => (float) $c->amount]);

        $balance = round($opening, 2);
        $rows = $in->concat($out)->sortBy([['date', 'asc'], ['order', 'asc']])->values()
            ->each(function ($row) use (&$balance) {
                $balance = round($balance + $row->in - $row->out, 2);
                $row->balance = $balance;
            });

        return ['opening' => round($opening, 2), 'rows' => $rows, 'closing' => $balance];
    }

    /** Count open handovers independently of the visible page and status filter. */
    public function waitingCount(User $salesman): int
    {
        return CashChallan::where('collected_by', $salesman->id)->whereNull('received_at')->count();
    }

    public function challans(User $salesman, string $status): LengthAwarePaginator
    {
        return CashChallan::where('collected_by', $salesman->id)->with('receivedBy:id,name')->withCount('payments')
            ->when($status === 'waiting', fn ($q) => $q->whereNull('received_at'))
            ->when($status === 'received', fn ($q) => $q->whereNotNull('received_at'))
            ->orderByDesc('challan_date')->orderByDesc('id')->paginate(50)->withQueryString();
    }

    /** Cash collected on or before the day and not yet on a challan. */
    public function loose(User $salesman, CarbonImmutable $day): Builder
    {
        return self::cash()->where('p.collected_by', $salesman->id)->whereNull('p.cash_challan_id')
            ->where('p.paid_on', '<', $day->addDay()->toDateString());
    }
}
