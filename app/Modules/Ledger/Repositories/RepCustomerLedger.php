<?php

namespace App\Modules\Ledger\Repositories;

use App\Modules\Billing\Repositories\InvoiceLineRepository;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Ledger\Support\StatementRange;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One medical rep's side of direct customers' accounts, on the same rules as the rep's "Due" on the
 * Direct sales statement: the rep's share of each invoice, less receipts matched to that rep; a credit
 * note removes the invoice and sends its receipts back to the account. Opening balances, claims, unlinked
 * returns and unmatched payments stay on the customer's account. Read only, amounts in paisa.
 */
class RepCustomerLedger
{
    public function __construct(private readonly AllocationRepository $allocations) {}

    /**
     * Every customer this rep has invoiced, with what they still owe on the rep's invoices at the cutoff
     * (largest first; settled customers show 0) and the customer's last payment to us.
     * $lines: direct invoice lines (invoice_lines il join invoices i) issued through the cutoff.
     */
    public function dueByCustomer(Builder $lines, Builder $customers, string $through, int $rep): Collection
    {
        $notCredited = fn ($q) => $q->selectRaw('1')->from('invoices as cn')
            ->whereColumn('cn.credit_note_for_id', 'i.id')->whereDate('cn.issued_on', '<=', $through);
        $shares = (clone $lines)->where('i.kind', 'invoice')->whereNotExists($notCredited)
            ->whereRaw('COALESCE('.InvoiceLineRepository::REP.',0)=?', [$rep])
            ->selectRaw('i.id AS invoice_id, i.customer_id, i.issued_on, ROUND(il.total*100) AS paisa');
        $paid = $this->allocations->active($through)->join('invoices as i', 'i.id', '=', 'a.invoice_id')
            ->whereRaw('COALESCE(a.medical_rep_id,0)=?', [$rep])
            ->selectRaw('a.invoice_id, i.customer_id, i.issued_on, -CAST(a.paisa AS SIGNED)');
        $open = DB::query()->fromSub($shares->unionAll($paid), 'x')->groupBy('invoice_id', 'customer_id', 'issued_on')
            ->selectRaw('invoice_id, customer_id, issued_on, SUM(paisa) AS due');

        $rows = DB::query()->fromSub($open, 'o')
            ->joinSub(clone $customers, 'c', 'c.id', '=', 'o.customer_id')
            ->groupBy('o.customer_id', 'c.name', 'c.area')
            ->selectRaw('o.customer_id, c.name, c.area, SUM(o.due) AS due,
                SUM(CASE WHEN o.due > 0 THEN 1 ELSE 0 END) AS invoices, MIN(CASE WHEN o.due > 0 THEN o.issued_on END) AS oldest')
            ->orderByDesc('due')->orderBy('c.name')->get();
        // The latest payment wins: keyBy keeps the last row for each customer.
        $last = DB::table('payments')->whereIntegerInRaw('customer_id', $rows->pluck('customer_id')->all())
            ->where('type', 'payment')->where('paid_on', '<=', $through)->orderBy('paid_on')->orderBy('id')
            ->get(['customer_id', 'paid_on', 'amount'])->keyBy('customer_id');

        return $rows->map(fn ($r) => (object) ['customer_id' => (int) $r->customer_id, 'name' => $r->name, 'area' => $r->area,
            'due' => (int) $r->due, 'invoices' => (int) $r->invoices, 'oldest' => $r->oldest ? substr($r->oldest, 0, 10) : null,
            'last_paid_on' => ($p = $last->get($r->customer_id)) ? substr($p->paid_on, 0, 10) : null,
            'last_paid' => $p ? (int) round(100 * (float) $p->amount) : null]);
    }

    /**
     * The customer's ledger for one rep over the dates: opening, entries with a running balance, closing.
     *
     * @return array{opening: int, closing: int, debit: int, credit: int, rows: Collection}
     */
    public function statement(Customer $customer, int $rep, StatementRange $range): array
    {
        $entries = $this->entries($customer->id, $rep, $range->to->toDateString());
        $from = $range->from->toDateString();
        $opening = (int) $entries->filter(fn ($e) => $e->date < $from)->sum(fn ($e) => $e->debit - $e->credit);
        $balance = $opening;
        $rows = $entries->filter(fn ($e) => $e->date >= $from)->values()->map(function ($e) use (&$balance) {
            $e->balance = $balance += $e->debit - $e->credit;

            return $e;
        });

        return ['opening' => $opening, 'closing' => $balance, 'debit' => (int) $rows->sum('debit'), 'credit' => (int) $rows->sum('credit'), 'rows' => $rows];
    }

    /**
     * Why the customer's balance and the reps' ledgers differ at the cutoff.
     *
     * @return array{balance: int, reps: array<int, int>, outside: int, opening: int, unmatched: int, other: int}
     */
    public function reconcile(Customer $customer, string $through): array
    {
        $bills = (int) round(100 * (float) DB::table('invoices')->where('customer_id', $customer->id)->where('issued_on', '<=', $through)->sum('total'));
        $credits = (int) round(100 * (float) DB::table('payments')->where('customer_id', $customer->id)->where('paid_on', '<=', $through)->sum('amount'));
        $receipts = (int) round(100 * (float) DB::table('payments')->where('customer_id', $customer->id)->where('type', 'payment')->where('paid_on', '<=', $through)->sum('amount'));
        $matched = (int) $this->allocations->active($through)->join('invoices as i', 'i.id', '=', 'a.invoice_id')
            ->where('i.customer_id', $customer->id)->sum('a.paisa');
        $opening = (int) round(100 * (float) $customer->opening_balance);
        $balance = $opening + $bills - $credits;

        $lines = DB::table('invoice_lines as il')->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->where('i.customer_id', $customer->id)->where('i.issued_on', '<=', $through);
        $notCredited = fn ($q) => $q->selectRaw('1')->from('invoices as cn')
            ->whereColumn('cn.credit_note_for_id', 'i.id')->whereDate('cn.issued_on', '<=', $through);
        $shares = $lines->where('i.kind', 'invoice')->whereNotExists($notCredited)
            ->selectRaw('COALESCE('.InvoiceLineRepository::REP.',0) AS rep_id, ROUND(il.total*100) AS paisa');
        $paid = $this->allocations->active($through)->join('invoices as i', 'i.id', '=', 'a.invoice_id')
            ->where('i.customer_id', $customer->id)->selectRaw('COALESCE(a.medical_rep_id,0), -CAST(a.paisa AS SIGNED)');
        $reps = DB::query()->fromSub($shares->unionAll($paid), 's')->groupBy('rep_id')
            ->selectRaw('rep_id, SUM(paisa) AS due')->pluck('due', 'rep_id')->map(fn ($p) => (int) $p)->filter()->all();

        $outside = $balance - array_sum($reps);
        $unmatched = $receipts - $matched;

        return ['balance' => $balance, 'reps' => $reps, 'outside' => $outside, 'opening' => $opening,
            'unmatched' => $unmatched, 'other' => $outside - $opening + $unmatched];
    }

    /** Every entry through the cutoff, oldest first: invoices (debit), matched receipts and credit notes (credit). */
    private function entries(int $customer, int $rep, string $through): Collection
    {
        $shares = DB::table('invoice_lines as il')->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->where('i.customer_id', $customer)->where('i.kind', 'invoice')->where('i.issued_on', '<=', $through)
            ->whereRaw('COALESCE('.InvoiceLineRepository::REP.',0)=?', [$rep])
            ->groupBy('i.id', 'i.number', 'i.issued_on')
            ->selectRaw('i.id, i.number, i.issued_on, SUM(ROUND(il.total*100)) AS paisa')->get()->keyBy('id');
        $matches = DB::table('invoice_allocations as a')->join('invoices as i', 'i.id', '=', 'a.invoice_id')
            ->join('payments as p', 'p.id', '=', 'a.payment_id')->leftJoin('users as u', 'u.id', '=', 'p.collected_by')
            ->where('i.customer_id', $customer)->where('a.applied_on', '<=', $through)
            ->whereRaw('COALESCE(a.medical_rep_id,0)=?', [$rep])
            ->get(['a.payment_id', 'a.invoice_id', 'a.applied_on', 'a.paisa', 'i.number', 'p.reference', 'u.name as collector']);
        $notes = DB::table('invoices')->whereIn('credit_note_for_id', $shares->keys()->merge($matches->pluck('invoice_id'))->unique()->all())
            ->where('issued_on', '<=', $through)->get(['id', 'number', 'issued_on', 'credit_note_for_id']);
        $noteFor = $notes->keyBy('credit_note_for_id');
        $day = fn ($d) => substr((string) $d, 0, 10);
        // A receipt matched after the invoice was credited no longer counts for it.
        $matches = $matches->reject(fn ($m) => ($n = $noteFor->get($m->invoice_id)) && $day($m->applied_on) > $day($n->issued_on));

        $entries = collect();
        foreach ($shares as $bill) {
            $entries->push((object) ['date' => $day($bill->issued_on), 'order' => 0, 'id' => (int) $bill->id, 'type' => 'invoice',
                'reference' => $bill->number, 'detail' => null, 'collector' => null, 'debit' => (int) $bill->paisa, 'credit' => 0]);
        }
        foreach ($matches->groupBy(fn ($m) => $m->payment_id.'|'.$day($m->applied_on)) as $group) {
            $first = $group->first();
            $entries->push((object) ['date' => $day($first->applied_on), 'order' => 1, 'id' => (int) $first->payment_id, 'type' => 'payment',
                'reference' => $first->reference, 'detail' => 'For '.$group->pluck('number')->unique()->join(', '),
                'collector' => $first->collector ?? 'Unknown', 'debit' => 0, 'credit' => (int) $group->sum('paisa')]);
        }
        foreach ($notes as $note) {
            $share = (int) ($shares->get($note->credit_note_for_id)?->paisa ?? 0);
            $released = (int) $matches->where('invoice_id', $note->credit_note_for_id)->sum('paisa');
            $net = $share - $released;
            if ($net !== 0) {
                $entries->push((object) ['date' => $day($note->issued_on), 'order' => 2, 'id' => (int) $note->id, 'type' => 'credit_note',
                    'reference' => $note->number, 'detail' => 'Cancels '.($shares->get($note->credit_note_for_id)?->number ?? 'an invoice').($released ? '; its receipts go back to the account' : ''),
                    'collector' => null, 'debit' => max(0, -$net), 'credit' => max(0, $net)]);
            }
        }

        return $entries->sortBy([['date', 'asc'], ['order', 'asc'], ['id', 'asc']])->values();
    }
}
