<?php

namespace App\Modules\Ledger\Repositories;

use App\Modules\Billing\Repositories\InvoiceLineRepository;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Ledger\Support\StatementRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Direct sales only. Calculate account balances before narrowing activity to a person. */
class DirectStatement
{
    public function exportRows(array $data): iterable
    {
        foreach ($data['activity'] as $line) {
            $bill = (int)$line->source === 0;
            $parts = $data[$bill ? 'sales' : 'cash']->get($line->entry_id, collect());
            $shares = $parts->map(fn ($part) => $data['reps']->get($part->rep_id,'Unassigned').' '.fmt_price($bill ? $part->amount : $part->paisa / 100));
            $unmatched = $line->entry_type === 'payment' ? round(-$line->amount-$parts->sum('paisa')/100,2) : 0;
            if ($unmatched > 0) {
                $shares->push('Unmatched '.fmt_price($unmatched));
            }
            yield [$line->name, substr($line->posted,0,10), LedgerRepository::TYPES[$line->entry_type].' '.($line->reference ?: '#'.$line->entry_id),
                $shares->join(', ') ?: 'Account only', $line->entry_type === 'payment' ? $data['collectors']->get($line->collector_id,'Unknown') : '',
                $line->amount > 0 ? $line->amount : '', $line->amount < 0 ? -$line->amount : '', abs($line->balance).($line->balance < 0 ? ' Cr' : ' Dr')];
        }
    }


    public function __construct(private readonly AccountDirectory $directory, private readonly AllocationRepository $allocations, private readonly RepCustomerLedger $repLedger) {}

    public function page(?array $allowed, StatementRange $range, array $filters, ?int $perPage): array
    {
        $direct = $this->directory->visibleDirectId($allowed) ?? abort(404);
        $from = $range->from->toDateString();
        $to = $range->to->toDateString();
        $next = $range->to->addDay()->toDateString();
        $customers = Customer::query()->where('distributor_id', $direct);
        $selected = null;
        if (! empty($filters['customer'])) {
            $selected = (clone $customers)->findOrFail($filters['customer']);
            $customers->whereKey($selected->id);
        }
        if (filled($filters['search'] ?? null)) {
            $term = '%'.$filters['search'].'%';
            $customers->where(fn ($q) => $q->matchingName($term)->orWhereLike('code', $term)->orWhereLike('area', $term));
        }
        $customers = $customers->select('id', 'name', 'area', 'opening_balance')->toBase();
        $events = $this->events($direct, $next);
        $ledger = DB::query()->fromSub($events, 'e')->joinSub($customers, 'c', 'c.id', '=', 'e.customer_id')
            ->selectRaw('e.*, c.name, c.area, ROUND(c.opening_balance + SUM(e.amount) OVER (
                PARTITION BY e.customer_id ORDER BY e.posted,e.source,e.entry_id ROWS UNBOUNDED PRECEDING),2) AS balance');
        $rows = DB::query()->fromSub($ledger, 'l')->where('posted', '>=', $from);
        $totals = DB::query()->fromSub($customers, 'c')->leftJoinSub(
            DB::query()->fromSub($events, 'ev')->groupBy('customer_id')
                ->selectRaw('customer_id, SUM(CASE WHEN posted < ? THEN amount ELSE 0 END) AS prior_amount, SUM(amount) AS movement', [$from]),
            'm', 'm.customer_id', '=', 'c.id')
            ->selectRaw('SUM(c.opening_balance+COALESCE(m.prior_amount,0)) AS opening, SUM(c.opening_balance+COALESCE(m.movement,0)) AS closing')->first();

        $lines = DB::table('invoice_lines as il')->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->where('i.distributor_id', $direct)->whereNotNull('i.customer_id')->where('i.issued_on', '<', $next);
        $matched = $this->allocations->active($to);
        $rep = isset($filters['rep']) ? (int) $filters['rep'] : null;
        $collector = isset($filters['collector']) ? (int) $filters['collector'] : null;
        if ($rep !== null) {
            $rows->where(function ($q) use ($rep, $lines, $matched) {
                $q->where(fn ($b) => $b->where('source', 0)->whereIn('entry_id', (clone $lines)
                    ->whereRaw('COALESCE('.InvoiceLineRepository::REP.',0)=?', [$rep])->select('i.id')))
                    ->orWhere(fn ($p) => $p->where('source', 1)->whereIn('entry_id', (clone $matched)
                        ->whereRaw('COALESCE(a.medical_rep_id,0)=?', [$rep])->select('a.payment_id')));
            });
        }
        if ($collector !== null) {
            $rows->where('entry_type', 'payment')->whereRaw('COALESCE(collector_id,0)=?', [$collector]);
        }
        $activity = $rows->orderByDesc('posted')->orderByDesc('source')->orderByDesc('entry_id')
            ->paginate($perPage ?? max(1, (clone $rows)->count()), ['*'], 'page', $perPage === null ? 1 : null)->withQueryString()->fragment('direct-activity');

        $bills = $activity->getCollection()->where('source', 0)->pluck('entry_id');
        $payments = $activity->getCollection()->where('source', 1)->pluck('entry_id');
        $sales = (clone $lines)->whereIntegerInRaw('i.id', $bills)
            ->selectRaw('i.id AS entry_id,'.InvoiceLineRepository::REP.' AS rep_id,SUM(il.total) AS amount')
            ->groupBy('i.id')->groupByRaw(InvoiceLineRepository::REP)->get()->groupBy('entry_id');
        $cash = (clone $matched)->whereIntegerInRaw('a.payment_id', $payments)
            ->selectRaw('a.payment_id AS entry_id,a.medical_rep_id AS rep_id,SUM(a.paisa) AS paisa')
            ->groupBy('a.payment_id', 'a.medical_rep_id')->get()->groupBy('entry_id');
        // Every active rep can be chosen (some sell only through distributors), plus former reps with direct sales.
        $reps = DB::table('medical_reps')->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', (clone $lines)->selectRaw(InvoiceLineRepository::REP)))
            ->orderBy('name')->pluck('name', 'id');
        $collectors = DB::table('users')->whereIn('id', DB::table('payments')->where('distributor_id', $direct)
            ->whereNotNull('customer_id')->where('paid_on', '<', $next)->select('collected_by'))->orderBy('name')->pluck('name', 'id');

        // A chosen rep: every customer they invoiced and what is still due on their invoices (adds up to their Due).
        $dueByCustomer = $rep === null ? collect() : $this->repLedger->dueByCustomer($lines, $customers, $to, $rep);
        $shares = $this->outstanding($lines, $matched, $customers, $to);
        $share = $rep === null ? null : $shares->get((int) $rep, 0);

        return compact('activity', 'totals', 'sales', 'cash', 'reps', 'collectors', 'selected', 'shares', 'share', 'rep', 'collector', 'dueByCustomer');
    }

    /** All direct invoice shares at the cutoff, in paisa, using the statement's allocation rules. */
    public function repShares(?array $allowed, CarbonImmutable $through): ?Collection
    {
        $direct = $this->directory->visibleDirectId($allowed);
        if (! $direct) {
            return null;
        }
        $customers = DB::table('customers')->where('distributor_id', $direct)->select('id');
        $lines = DB::table('invoice_lines as il')->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->where('i.distributor_id', $direct)->whereNotNull('i.customer_id')->where('i.issued_on', '<', $through->addDay()->toDateString());
        $date = $through->toDateString();

        return $this->outstanding($lines, $this->allocations->active($date), $customers, $date);
    }

    private function events(int $direct, string $next): Builder
    {
        $bills = DB::table('invoices')->where('distributor_id', $direct)->whereNotNull('customer_id')->where('issued_on', '<', $next)
            ->selectRaw('customer_id,id AS entry_id,0 AS source,DATE(issued_on) AS posted,kind AS entry_type,number AS reference,total AS amount,NULL AS collector_id,created_at');
        $payments = DB::table('payments')->where('distributor_id', $direct)->whereNotNull('customer_id')->where('paid_on', '<', $next)
            ->selectRaw('customer_id,id,1,DATE(paid_on),type,reference,-amount,collected_by,created_at');

        return $bills->unionAll($payments);
    }

    /** Invoice exposure at cutoff. The account alone carries opening debt, unmatched credits and standalone returns. */
    private function outstanding(Builder $lines, Builder $matched, Builder $customers, string $to)
    {
        $sales = $lines->joinSub($customers, 'c', 'c.id', '=', 'i.customer_id')->where('i.kind', 'invoice')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('invoices as cn')
                ->whereColumn('cn.credit_note_for_id', 'i.id')->whereDate('cn.issued_on', '<=', $to))
            ->selectRaw('COALESCE('.InvoiceLineRepository::REP.',0) AS rep_id, ROUND(il.total*100) AS paisa');
        $paid = $matched->join('invoices as b', 'b.id', '=', 'a.invoice_id')->joinSub($customers, 'c', 'c.id', '=', 'b.customer_id')
            ->selectRaw('COALESCE(a.medical_rep_id,0),-CAST(a.paisa AS SIGNED)');

        return DB::query()->fromSub($sales->unionAll($paid), 'shares')->groupBy('rep_id')
            ->selectRaw('rep_id, SUM(paisa) AS outstanding')->pluck('outstanding', 'rep_id')->map(fn ($paisa) => (int) $paisa);
    }
}
