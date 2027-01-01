<?php

namespace App\Modules\Ledger\Repositories;

use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Ledger\Enums\PaymentType;
use App\Modules\Ledger\Models\Payment;
use App\Modules\Ledger\Support\Account;
use App\Modules\Ledger\Support\PaymentSplit;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AllocationRepository
{
    /** A linked credit releases the cash on its effective day without rewriting the receipt. */
    public function active(string $through): Builder
    {
        return DB::table('invoice_allocations as a')->where('a.applied_on', '<=', $through)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('invoices as cn')
                ->whereColumn('cn.credit_note_for_id', 'a.invoice_id')->whereDate('cn.issued_on', '<=', $through));
    }

    public function lockAccount(Account $account): void
    {
        $owner = $account->customer ?? $account->distributor;
        $owner->newQuery()->lockForUpdate()->findOrFail($owner->id);
    }

    public function receipt(Account $account, int $id, bool $lock = false): Payment
    {
        return $account->payments(Payment::query())->where('type', PaymentType::Payment)
            ->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
    }

    public function matchDates(int $payment): Collection
    {
        return DB::table('invoice_allocations')->where('payment_id', $payment)->distinct()->pluck('applied_on');
    }

    /** For posting, reserve later matches as well, even on a backdated payment. */
    public function invoices(Account $account, string $through, bool $posting = false): Collection
    {
        $bills = $account->invoices(Invoice::query())->where('kind', InvoiceKind::Invoice)
            ->whereDate('issued_on', '<=', $through)->where('total', '>', 0)
            ->when($posting, fn ($q) => $q->where('status', InvoiceStatus::Issued)->lockForUpdate(),
                fn ($q) => $q->whereNotExists(fn ($c) => $c->selectRaw('1')->from('invoices as cn')
                    ->whereColumn('cn.credit_note_for_id', 'invoices.id')->whereDate('cn.issued_on', '<=', $through)))
            ->orderBy('issued_on')->orderBy('id')->with('lines:invoice_id,rep_source,credited_rep_id,total')->get(['id', 'number', 'total', 'issued_on', 'medical_rep_id']);

        $matched = DB::table('invoice_allocations')->whereIntegerInRaw('invoice_id', $bills->modelKeys())
            ->when(! $posting, fn ($q) => $q->where('applied_on', '<=', $through), fn ($q) => $q->lockForUpdate())
            ->get(['invoice_id', 'medical_rep_id', 'paisa'])->groupBy('invoice_id');

        return $bills->mapWithKeys(function ($bill) use ($matched) {
            $total = PaymentSplit::paisa($bill->total);
            $shares = [];
            foreach ($bill->lines as $line) {
                $rep = (int) ($line->rep_source === null ? $bill->medical_rep_id : $line->credited_rep_id);
                $shares[$rep] = ($shares[$rep] ?? 0) + PaymentSplit::paisa($line->total);
            }
            // Never guess who owns a legacy invoice with missing or inconsistent lines.
            if (array_sum($shares) !== $total || min($shares) < 0) {
                $shares = [0 => $total];
            }
            foreach ($matched->get($bill->id, []) as $match) {
                $shares[(int) $match->medical_rep_id] -= (int) $match->paisa;
            }
            $due = array_sum($shares);

            return [$bill->id => [
                'number' => $bill->number, 'date' => $bill->issued_on->toDateString(), 'total' => $total,
                'paid' => $total - $due, 'due' => $due, 'shares' => $shares,
                'status' => $due === 0 ? 'Paid' : ($due === $total ? 'Unpaid' : 'Partly paid'),
            ]];
        });
    }

    public function receipts(Account $account, string $through): Collection
    {
        $receipts = $account->payments(Payment::query())->where('type', PaymentType::Payment)
            ->whereDate('paid_on', '<=', $through)->orderBy('paid_on')->orderBy('id')->get(['id', 'amount', 'paid_on', 'reference']);
        $applied = $this->active($through)->join('invoices as i', 'i.id', '=', 'a.invoice_id')
            ->whereIntegerInRaw('a.payment_id', $receipts->modelKeys())->groupBy('a.payment_id', 'i.number', 'a.applied_on')
            ->selectRaw('a.payment_id,i.number,a.applied_on,SUM(a.paisa) AS paid')->orderBy('a.applied_on')->get()->groupBy('payment_id');

        return $receipts->mapWithKeys(function ($receipt) use ($applied) {
            $matches = $applied->get($receipt->id, collect());

            return [$receipt->id => ['date' => $receipt->paid_on->toDateString(), 'reference' => $receipt->reference, 'matches' => $matches,
                'free' => PaymentSplit::paisa($receipt->amount) - (int) $matches->sum('paid')]];
        });
    }
}
