<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Sales\Support\MonthLock;
use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Repositories\InvoiceRepository;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;
use DomainException;

/**
 * Freezes a month's confirmed sales for a distributor or one customer into a numbered document:
 * an invoice for what was sold, or a return invoice for what came back.
 */
class IssueInvoice extends Action
{
    public function __construct(private readonly InvoiceRepository $invoices) {}

    public function handle(Distributor $distributor, ?Customer $customer, CarbonImmutable $period, User $user, InvoiceKind $kind = InvoiceKind::Invoice): Invoice
    {
        MonthLock::assertOpen($period, 'its invoices');
        if (! in_array($kind, InvoiceKind::issuable(), true)) {
            throw new DomainException('A credit note is made by cancelling an invoice, not issued on its own.');
        }

        $lines = $this->invoices->lines($distributor, $customer, $period, $kind);
        if ($lines === []) {
            throw new DomainException($kind === InvoiceKind::ReturnInvoice
                ? 'There are no returns to put on a return invoice for '.$period->format('F Y').'.'
                : 'There are no confirmed sales to invoice for '.$period->format('F Y').'.');
        }

        $invoice = $this->transaction(function () use ($distributor, $customer, $period, $user, $lines, $kind) {
            // One issue at a time per distributor, so two clicks cannot both pass the check below.
            Distributor::whereKey($distributor->id)->lockForUpdate()->first();

            if ($existing = $this->invoices->overlapping($distributor, $customer, $period, $kind)) {
                $what = mb_strtolower($kind->label());
                throw new DomainException(match (true) {
                    $existing->customer_id === null && $customer !== null => "{$existing->number} already covers every customer of {$distributor->name} for {$period->format('F Y')}. Cancel it with a credit note before issuing a {$what} for one customer.",
                    $existing->customer_id !== null && $customer === null => "{$existing->number} is already issued to {$existing->customer->name}, so a distributor-wide {$what} would bill those sales twice. Cancel the customer {$what}s first, or keep issuing per customer.",
                    default => "A {$what} for this account and month is already issued ({$existing->number}). Cancel it with a credit note first.",
                });
            }

            $invoice = $this->invoices->create($this->invoices->totals($lines) + [
                'number' => $this->invoices->nextNumber($kind, $period),
                'kind' => $kind,
                'distributor_id' => $distributor->id,
                'customer_id' => $customer?->id,
                'period' => $period->startOfMonth(),
                'status' => InvoiceStatus::Issued,
                'issued_by' => $user->id,
                'issued_at' => now(),
            ]);
            $invoice->lines()->createMany($lines);

            return $invoice;
        });

        $this->log('Issued '.mb_strtolower($kind->label()), "{$invoice->number} to {$invoice->billTo()}, ".fmt_rs($invoice->total));

        return $invoice;
    }
}
