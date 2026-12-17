<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Repositories\InvoiceRepository;
use App\Modules\Sales\Enums\StockMovementType;
use App\Modules\Sales\Models\StockMovement;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;
use DomainException;

/**
 * Writes off stock that can't be sold (expired, very old, damaged), on a date, with a comment saying why:
 *  - numbered TO-yymm-0001 and valued at trade price, with no sales tax or withholding tax;
 *  - the units leave stock on that date;
 *  - it goes to no account, so no ledger is touched and no sale or incentive is posted.
 * A mistake is corrected by cancelling it with a credit note, which brings the stock back.
 */
class IssueTransferOut extends Action
{
    public function __construct(private readonly InvoiceRepository $invoices) {}

    /** @param list<array{product_id: int, units: float}> $lines */
    public function handle(CarbonImmutable $date, array $lines, string $comment, User $user, ?string $reference = null): Invoice
    {
        if ($lines === []) {
            throw new DomainException('Add at least one product line.');
        }
        if (trim($comment) === '') {
            throw new DomainException('Add a comment saying why the stock is transferred out.');
        }
        MonthLock::assertOpen($date, 'its invoices');

        $priced = $this->invoices->priceTransferOut($lines, $date);
        $period = $date->startOfMonth();

        $invoice = $this->transaction(function () use ($date, $period, $priced, $comment, $reference, $user) {
            $invoice = $this->invoices->create($this->invoices->totals($priced) + [
                'number' => $this->invoices->nextNumber(InvoiceKind::TransferOut, $period),
                'kind' => InvoiceKind::TransferOut,
                'distributor_id' => null,
                'customer_id' => null,
                'period' => $period->toDateString(),
                'issued_on' => $date->toDateString(),
                'print_snapshot' => InvoicePrintDetails::snapshot(null, false),
                'reference' => $reference,
                'note' => trim($comment),
                'status' => InvoiceStatus::Issued,
                'issued_by' => $user->id,
                'issued_at' => now(),
            ]);
            $invoice->lines()->createMany($priced);

            foreach ($priced as $line) {
                StockMovement::create([
                    'product_id' => $line['product_id'],
                    'invoice_id' => $invoice->id,
                    'type' => StockMovementType::TransferOut,
                    'units' => -$line['units'],
                    'moved_on' => $date->toDateString(),
                    'note' => "{$invoice->number} · ".mb_substr(trim($comment), 0, 150),
                ]);
            }

            return $invoice;
        });

        $this->log('Transferred out stock', "{$invoice->number}, {$date->format('j M Y')}, ".fmt_num($invoice->units).' units, '.fmt_rs($invoice->total).": {$invoice->note}");

        return $invoice;
    }
}
