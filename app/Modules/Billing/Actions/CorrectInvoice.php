<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Repositories\InvoiceRepository;
use App\Modules\Ledger\Support\Account;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;
use DomainException;

class CorrectInvoice extends Action
{
    public function __construct(
        private readonly InvoiceRepository $invoices,
        private readonly CancelInvoice $cancel,
        private readonly IssueInvoice $issue,
    ) {}

    public function handle(int $id, string $reason, Account $account, CarbonImmutable $date, array $lines, array $details, User $user): Invoice
    {
        return $this->transaction(function () use ($id, $reason, $account, $date, $lines, $details, $user) {
            $original = $this->invoices->forCorrection($id, $user, lock: true);
            if ($original->customer_id !== $account->customer?->id || $original->distributor_id !== $account->distributor->id ||
                ! $original->issued_on?->isSameDay($date) || blank($reason)) {
                throw new DomainException('A correction needs a reason and the original account and date.');
            }

            // Reversal and replacement belong to the original day. Existing receipts stay on the account.
            $this->cancel->handle($original, $reason, $user, correction: true);
            $replacement = $this->issue->handle($account, $date, InvoiceKind::Invoice, $lines, $user, ['replaces_id' => $id] + $details);
            $this->log('Corrected invoice', $original->number.' replaced by '.$replacement->number);

            return $replacement;
        });
    }
}
