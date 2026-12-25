<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Repositories\InvoiceRepository;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Models\StockMovement;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;
use DomainException;

/** Cancels an issued invoice and issues a credit note that reverses every line. Returns the credit note. */
class CancelInvoice extends Action
{
    private const AMOUNTS = ['discount_amount', 'units', 'bonus', 'value', 'sales_tax', 'withholding_tax', 'total'];

    public function __construct(private readonly InvoiceRepository $invoices) {}

    public function handle(Invoice $invoice, string $reason, User $user, bool $correction = false): Invoice
    {
        MonthLock::assertOpen($invoice->period, 'its invoices');
        if ($invoice->isCreditNote() || $invoice->status !== InvoiceStatus::Issued) {
            throw new DomainException('Only an issued invoice can be cancelled.');
        }

        $note = $this->transaction(function () use ($invoice, $reason, $user, $correction) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->status !== InvoiceStatus::Issued) {
                throw new DomainException('This invoice has already been cancelled.');
            }
            $note = $this->invoices->create($this->negate($invoice->only(self::AMOUNTS)) + [
                'number' => $this->invoices->nextNumber(InvoiceKind::CreditNote, CarbonImmutable::parse($invoice->period)),
                'kind' => InvoiceKind::CreditNote,
                'distributor_id' => $invoice->distributor_id,
                'customer_id' => $invoice->customer_id,
                'bill_to_snapshot' => $invoice->billTo(),
                'discount_percent' => $invoice->discount_percent,
                'print_snapshot' => $invoice->print_snapshot === null ? null : array_diff_key($invoice->print_snapshot, ['balance_at_issue' => true]),
                'medical_rep_id' => $invoice->medical_rep_id,   // takes the incentive back from the same rep
                'period' => $invoice->period,
                'issued_on' => $correction ? $invoice->issued_on->toDateString() : now()->toDateString(),
                'status' => InvoiceStatus::Issued,
                'credit_note_for_id' => $invoice->id,
                'issued_by' => $user->id,
                'issued_at' => now(),
                'cancel_reason' => $reason,
            ]);
            $note->lines()->createMany($invoice->loadMissing('lines')->lines->map(fn ($l) => $l->only(['batch_number', 'expiry_date']) + ['incentive' => -1 * (float) $l->incentive] + $this->negate(
                $l->only(['discount_percent', 'discount_amount', 'credited_rep_id', 'rep_source', 'retail_price', 'pack_incentive', 'product_id', 'product_name', 'units', 'bonus', 'rate', 'value', 'sales_tax_rate', 'sales_tax', 'withholding_tax_rate', 'withholding_tax', 'total', 'exfp_price', 'cost_price', 'incentive_rate', 'bonus_price']),
            ))->all());

            // Undo what issuing did: the stock it moved and, for a direct customer, the sales it posted.
            StockMovement::where('invoice_id', $invoice->id)->delete();
            SaleLine::where('invoice_id', $invoice->id)->delete();

            $this->invoices->update($invoice, ['status' => InvoiceStatus::Cancelled, 'cancelled_by' => $user->id, 'cancelled_at' => now(), 'cancel_reason' => $reason]);

            return $note;
        });

        $this->log('Cancelled invoice', "{$invoice->number} with credit note {$note->number}: {$reason}");

        return $note;
    }

    /** Flips the sign of the amount fields, leaving rates and names as they are. */
    private function negate(array $row): array
    {
        foreach (self::AMOUNTS as $key) {
            if (array_key_exists($key, $row)) {
                $row[$key] = -1 * (float) $row[$key];
            }
        }

        return $row;
    }
}
