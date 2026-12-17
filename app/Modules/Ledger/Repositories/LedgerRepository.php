<?php

namespace App\Modules\Ledger\Repositories;

use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Imports\Models\Import;
use App\Modules\Ledger\Enums\PaymentType;
use App\Modules\Ledger\Models\Payment;
use App\Modules\Ledger\Support\Account;
use App\Modules\Ledger\Support\StatementRange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Each account's position with the company: opening balance, plus invoices (debit), less return
 * invoices, credit notes and payments (credit). An account is a distributor or a direct customer.
 * Entries are dated by the invoice date and the payment date, so the statement matches the one the
 * distributor keeps and the two can be checked against each other at month end.
 */
class LedgerRepository
{
    public const TYPES = ['invoice' => 'Sale', 'return' => 'Sale return', 'credit_note' => 'Credit note',
        'payment' => 'Payment', 'discount_claim' => 'Discount claim', 'bonus_claim' => 'Bonus claim'];

    public function fullRange(Account $account): StatementRange
    {
        $bills = $account->invoices(Invoice::query())->selectRaw('MIN(issued_on) AS first_day, MAX(issued_on) AS last_day')->toBase()->first();
        $payments = $account->payments(Payment::query())->selectRaw('MIN(paid_on) AS first_day, MAX(paid_on) AS last_day')->toBase()->first();
        $today = CarbonImmutable::today()->toDateString();
        $first = min($bills->first_day ?? $today, $payments->first_day ?? $today);
        $last = max($bills->last_day ?? $today, $payments->last_day ?? $today, $today);

        return StatementRange::between(CarbonImmutable::parse($first)->startOfDay(), CarbonImmutable::parse($last)->startOfDay(), null);
    }

    public function currentBalance(Account $account): float
    {
        return round($account->openingBalance() + $account->invoices(Invoice::query())->sum('total')
            - $account->payments(Payment::query())->sum('amount'), 2);
    }

    /**
     * One row per account for a month, like the Skyline "Balances" table.
     *
     * @return list<array{account: Account, opening: float, invoiced: float, due: float, received: float, balance: float, status: mixed}>
     */
    public function month(CarbonImmutable $period, ?array $allowed = null, ?CarbonImmutable $through = null): array
    {
        $start = $period->startOfMonth()->toDateString();
        // Up to (not including) the day after the cutoff, so an entry on the last day counts even where
        // dates are stored with a time (SQLite).
        $next = ($through ?? $period->endOfMonth())->addDay()->toDateString();

        $invBefore = $this->invoiceTotals(fn ($q) => $q->where('issued_on', '<', $start));
        $invDuring = $this->invoiceTotals(fn ($q) => $q->where('issued_on', '>=', $start)->where('issued_on', '<', $next));
        $paidBefore = $this->paymentTotals(fn ($q) => $q->where('paid_on', '<', $start));
        $paidDuring = $this->paymentTotals(fn ($q) => $q->where('paid_on', '>=', $start)->where('paid_on', '<', $next));
        $status = Import::where('period', '>=', $start)->where('period', '<', $next)->latest('id')->get(['distributor_id', 'status'])->unique('distributor_id')->pluck('status', 'distributor_id');

        return Account::all($allowed)->map(function (Account $a) use ($invBefore, $invDuring, $paidBefore, $paidDuring, $status) {
            $k = $a->key();
            $opening = round($a->openingBalance() + ($invBefore[$k] ?? 0) - ($paidBefore[$k] ?? 0), 2);
            $invoiced = round($invDuring[$k] ?? 0, 2);
            $received = round($paidDuring[$k] ?? 0, 2);

            return [
                'account' => $a, 'opening' => $opening, 'invoiced' => $invoiced, 'due' => round($opening + $invoiced, 2),
                'received' => $received, 'balance' => round($opening + $invoiced - $received, 2),
                'status' => $a->isDirectCustomer() ? null : ($status[$a->distributor->id] ?? null),
            ];
        })->values()->all();
    }

    /**
     * One account's entries between two dates (a year, a month, a single day): the balance on the
     * "from" date, every invoice, return, credit note and payment in between with a running balance,
     * and the balance at the end of the "to" date.
     *
     * @return array{opening: float, rows: list<array<string, mixed>>, debit: float, credit: float, paid: float, claims: float, returns: float, closing: float}
     */
    public function statement(Account $account, StatementRange $range): array
    {
        $from = $range->from->toDateString();
        $next = $range->to->addDay()->toDateString(); // up to the end of the "to" date

        $opening = $account->openingBalance()
            + (float) $account->invoices(Invoice::query())->where('issued_on', '<', $from)->sum('total')
            - (float) $account->payments(Payment::query())->where('paid_on', '<', $from)->sum('amount');

        $invoices = $account->invoices(Invoice::query())->where('issued_on', '>=', $from)->where('issued_on', '<', $next)
            ->orderBy('id')->with(['creditNoteFor:id,number', 'medicalRep:id,name', 'lines.creditedRep:id,name'])->withCount('lines')->get()
            ->map(fn (Invoice $i) => [
                'date' => CarbonImmutable::parse($i->issued_on),
                'created_at' => $i->created_at,
                'kind' => 'invoice',
                'entry' => $i->kind->value,
                'type' => match ($i->kind) {
                    InvoiceKind::ReturnInvoice => 'Sale return',
                    InvoiceKind::CreditNote => 'Credit note',
                    default => 'Sale',
                },
                'tone' => $i->kind === InvoiceKind::Invoice ? 'mute' : 'warn',
                'number' => $i->number,
                // Like the distributor's narration: what was billed, the bonus and both taxes.
                'detail' => implode(' · ', array_filter([
                    $i->creditNoteFor ? 'Cancels '.$i->creditNoteFor->number.($i->cancel_reason ? ': '.$i->cancel_reason : '') : null,
                    $i->kind !== InvoiceKind::CreditNote ? fmt_num(abs($i->units)).' units'.((float) $i->bonus ? ' + '.fmt_num(abs($i->bonus)).' bonus' : '').' ('.$i->lines_count.' '.str('product')->plural($i->lines_count).')' : null,
                    $i->discount_amount ? 'TP discount '.fmt_price(abs($i->discount_amount)) : null,
                    'Value '.fmt_price(abs($i->value)),
                    'ST '.fmt_price(abs($i->sales_tax)),
                    'WHT '.fmt_price(abs($i->withholding_tax)),
                    'MR '.$i->repLabel(),
                    $i->reference ? 'Ref '.$i->reference : null,
                ])),
                'what' => $i->kind->label().' '.$i->number,
                'invoice_id' => $i->id,
                'debit' => $i->total > 0 ? $i->total : 0.0,
                'credit' => $i->total < 0 ? -$i->total : 0.0,
            ]);

        $payments = $account->payments(Payment::query())->where('paid_on', '>=', $from)->where('paid_on', '<', $next)->orderBy('id')->with(['recordedBy:id,name', 'collector:id,name'])->get()
            ->map(fn (Payment $p) => [
                'date' => CarbonImmutable::parse($p->paid_on),
                'created_at' => $p->created_at,
                'kind' => 'payment',
                'entry' => $p->type->value,
                'type' => $p->type->label(),
                'tone' => $p->type->tone(),
                'number' => 'Entry #'.$p->id,
                'detail' => implode(' · ', array_filter([$p->method?->label(), $p->reference ? 'Ref '.$p->reference : null, $p->note,
                    $p->type === PaymentType::Payment ? 'Collected by '.($p->collector?->name ?? 'unknown') : null,
                    $p->recordedBy ? 'Entered by '.$p->recordedBy->name : null,
                ])),
                'what' => $p->type->label().' · Entry #'.$p->id,
                'payment_id' => $p->id,
                'is_claim' => $p->type !== PaymentType::Payment,
                'debit' => 0.0,
                'credit' => $p->amount,
            ]);

        // Same day: invoices post before the payments against them.
        $entries = $invoices->concat($payments)->sortBy(fn ($e) => $e['date']->format('Ymd').($e['kind'] === 'invoice' ? '0' : '1'))->values();

        $balance = round($opening, 2);
        $rows = $entries->map(function ($e) use (&$balance) {
            $balance = round($balance + $e['debit'] - $e['credit'], 2);

            return $e + ['balance' => $balance];
        })->all();

        return [
            'opening' => round($opening, 2),
            'rows' => $rows,
            'debit' => round($entries->sum('debit'), 2),
            'credit' => round($entries->sum('credit'), 2),
            // What the credits were: money received, claims settled, and goods back or invoices cancelled.
            'paid' => round($payments->where('is_claim', false)->sum('credit'), 2),
            'claims' => round($payments->where('is_claim', true)->sum('credit'), 2),
            'sales' => round($invoices->where('entry', 'invoice')->sum('debit'), 2),
            'goodsReturned' => round($invoices->where('entry', 'return')->sum('credit'), 2),
            // A credit note reversing a return is a debit.
            'creditNotes' => round($invoices->where('entry', 'credit_note')->sum(fn ($row) => $row['credit'] - $row['debit']), 2),
            'returns' => round($invoices->sum('credit'), 2),
            'closing' => $balance,
        ];
    }

    /** Filter only after computing every running balance. Summary amounts still cover the full range. */
    public function history(Account $account, StatementRange $range, ?string $entry): array
    {
        $s = $this->statement($account, $range);
        if ($entry) {
            $s['rows'] = array_values(array_filter($s['rows'], fn ($row) => $row['entry'] === $entry));
        }

        return $s;
    }

    /** What each account owes today, keyed by account key ("d:5", "c:42"). @return Collection<string, float> */
    public function balances(?array $allowed = null): Collection
    {
        $invoiced = $this->invoiceTotals();
        $paid = $this->paymentTotals();

        return Account::all($allowed)->mapWithKeys(fn (Account $a) => [
            $a->key() => round($a->openingBalance() + ($invoiced[$a->key()] ?? 0) - ($paid[$a->key()] ?? 0), 2),
        ]);
    }

    /** When each account last paid, keyed by account key. */
    public function lastPaid(): Collection
    {
        return Payment::groupBy('distributor_id', 'customer_id')->selectRaw('distributor_id, customer_id, MAX(paid_on) AS paid_on')->get()
            ->mapWithKeys(fn ($r) => [$this->key((int) $r->distributor_id, $r->customer_id) => $r->paid_on]);
    }

    /** @return array<string, float> invoice totals (invoices less returns and credit notes) per account key */
    private function invoiceTotals(?callable $where = null): array
    {
        // Transfers out (and their credit notes) belong to no account.
        return Invoice::query()->whereNotNull('distributor_id')->when($where, $where)->groupBy('distributor_id', 'customer_id')
            ->selectRaw('distributor_id, customer_id, SUM(total) AS amount')->toBase()->get()
            ->groupBy(fn ($r) => $this->key((int) $r->distributor_id, $r->customer_id))
            ->map(fn ($rows) => (float) $rows->sum('amount'))->all();
    }

    /** @return array<string, float> */
    private function paymentTotals(?callable $where = null): array
    {
        return Payment::query()->when($where, $where)->groupBy('distributor_id', 'customer_id')
            ->selectRaw('distributor_id, customer_id, SUM(amount) AS amount')->toBase()->get()
            ->groupBy(fn ($r) => $this->key((int) $r->distributor_id, $r->customer_id))
            ->map(fn ($rows) => (float) $rows->sum('amount'))->all();
    }

    /** A direct customer's entries are theirs; anything else of a distributor is the distributor's. */
    private function key(int $distributorId, mixed $customerId): string
    {
        $this->directId ??= (int) (Distributor::where('is_direct', true)->value('id') ?? 0);

        return $customerId && $distributorId === $this->directId ? 'c:'.$customerId : 'd:'.$distributorId;
    }

    private ?int $directId = null;
}
