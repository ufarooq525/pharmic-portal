<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Repositories\InvoiceRepository;
use App\Modules\Distribution\Repositories\ProductRepRepository;
use App\Modules\Ledger\Repositories\AllocationRepository;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Modules\Ledger\Support\Account;
use App\Modules\Sales\Enums\StockMovementType;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Models\StockMovement;
use App\Modules\Sales\Repositories\StockBatches;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;
use DomainException;

/**
 * Issues an invoice (goods going out) or a return invoice (goods coming back) to a distributor or a
 * direct customer, on a date, from the lines typed in:
 *  - the lines are priced at that date's rates and frozen with a number (INV-/RET-yymm-0001);
 *  - stock goes out (sold + bonus units) or, for a return, comes back in, on that date, from each line's batch
 *    (an invoice line with no batch takes the earliest expiry, and one bigger than its batch is split across batches);
 *  - the account's ledger is charged (a return invoice credits it);
 *  - it counts for the medical rep chosen on it (a direct customer's own rep when none is given):
 *    the rep's incentive is the lines' Ex-FP value × each product's incentive %;
 *  - for a direct customer, the lines are also posted as sales, so the sales reports count them.
 * A mistake is corrected by cancelling it with a credit note, which undoes all of this.
 */
class IssueInvoice extends Action
{
    public function __construct(
        private readonly InvoiceRepository $invoices,
        private readonly ProductRepRepository $assignments,
        private readonly AllocationRepository $allocations,
        private readonly LedgerRepository $ledger,
        private readonly StockBatches $batches,
    ) {}

    /**
     * Omit medical_rep_id to use the direct customer's rep. Explicit null means no rep.
     *
     * @param  list<array{product_id: int, units: float, bonus: ?float}>  $lines
     * @param  array{reference?: ?string, note?: ?string, medical_rep_id?: ?int}  $details
     */
    public function handle(Account $account, CarbonImmutable $date, InvoiceKind $kind, array $lines, User $user, array $details = []): Invoice
    {
        if (! in_array($kind, InvoiceKind::issuable(), true)) {
            throw new DomainException('A credit note is made by cancelling an invoice, not issued on its own.');
        }
        if ($lines === []) {
            throw new DomainException('Add at least one product line.');
        }
        MonthLock::assertOpen($date, 'its invoices');

        $priced = $this->invoices->price($lines, $date, $kind, $details['discount_percent'] ?? 0);
        if ($kind === InvoiceKind::Invoice) {
            $priced = $this->batches->allocate($priced);
        }
        [$repId, $priced] = $this->assignments->invoice($account, $date, $priced, $details);
        $period = $date->startOfMonth();

        $invoice = $this->transaction(function () use ($account, $date, $period, $kind, $priced, $user, $details, $repId) {
            $this->allocations->lockAccount($account);
            $totals = $this->invoices->totals($priced);
            $snapshot = InvoicePrintDetails::snapshot($account, (bool) ($details['warranty'] ?? false));
            // The account as it stood at issue, including earlier receipts. No cash is posted by this action.
            $previous = $this->ledger->currentBalance($account);
            $snapshot['balance_at_issue'] = ['previous' => $previous, 'closing' => round($previous + $totals['total'], 2)];
            $invoice = $this->invoices->create($totals + [
                'number' => $this->invoices->nextNumber($kind, $period),
                'kind' => $kind,
                'distributor_id' => $account->distributor->id,
                'customer_id' => $account->customer?->id,
                'discount_percent' => $details['discount_percent'] ?? 0,
                'print_snapshot' => $snapshot,
                'replaces_id' => $details['replaces_id'] ?? null,
                'bill_to_snapshot' => $account->customer?->billingLabel() ?? $account->distributor->name.', '.$account->distributor->city,
                'medical_rep_id' => $repId,
                'period' => $period->toDateString(),
                'issued_on' => $date->toDateString(),
                'reference' => $details['reference'] ?? null,
                'note' => $details['note'] ?? null,
                'status' => InvoiceStatus::Issued,
                'issued_by' => $user->id,
                'issued_at' => now(),
            ]);
            $invoice->lines()->createMany($priced);

            foreach ($priced as $line) {
                // Sold and bonus units leave stock; a return brings them back (its figures are negative).
                StockMovement::create([
                    'product_id' => $line['product_id'],
                    'invoice_id' => $invoice->id,
                    'type' => $kind === InvoiceKind::ReturnInvoice ? StockMovementType::Return : StockMovementType::Sale,
                    'units' => -($line['units'] + $line['bonus']),
                    'batch_number' => $line['batch_number'] ?? null,
                    'expiry_date' => $line['expiry_date'] ?? null,
                    'moved_on' => $date->toDateString(),
                    'note' => "{$invoice->number} · {$account->name()}",
                ]);

                if ($account->isDirectCustomer()) {
                    $valueExfp = round($line['units'] * $line['exfp_price'], 2);
                    SaleLine::create([
                        'credited_rep_id' => $line['credited_rep_id'],
                        'rep_source' => $line['rep_source'],
                        'invoice_id' => $invoice->id,
                        'distributor_id' => $account->distributor->id,
                        'customer_id' => $account->customer->id,
                        'product_id' => $line['product_id'],
                        'period' => $period->toDateString(),
                        'units' => $line['units'],
                        'bonus_units' => $line['bonus'],
                        'bonus_rule' => 'invoice',
                        'trade_price' => $line['rate'],
                        'exfp_price' => $line['exfp_price'],
                        'cost_price' => $line['cost_price'],
                        'value_tp' => $line['value'],
                        'value_exfp' => $valueExfp,
                        'sales_tax_rate' => $line['sales_tax_rate'],
                        'sales_tax' => $line['sales_tax'],
                        'withholding_tax_rate' => $line['withholding_tax_rate'],
                        'withholding_tax' => $line['withholding_tax'],
                        'incentive_rate' => $line['incentive_rate'],
                        'incentive' => $line['incentive'],
                    ]);
                }
            }

            if ($account->isDirectCustomer() && $account->customer->last_seen->lt($period)) {
                $account->customer->update(['last_seen' => $period->toDateString()]);
            }

            return $invoice;
        });

        $this->log('Issued '.mb_strtolower($kind->label()), "{$invoice->number} to {$account->name()}, {$date->format('j M Y')}, ".fmt_rs($invoice->total, 2));

        return $invoice;
    }
}
