<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Billing\Models\DummyInvoice;
use App\Modules\Billing\Repositories\DummyInvoiceRepository;
use App\Modules\Ledger\Support\Account;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;

class SaveDummyInvoice extends Action
{
    public function __construct(private readonly DummyInvoiceRepository $documents) {}

    public function handle(Account $account, CarbonImmutable $date, array $lines, array $details, User $user): DummyInvoice
    {
        MonthLock::assertOpen($date, 'its dummy invoices');
        $quote = $this->documents->quote($lines, $date, $details['discount_percent']);

        return $this->transaction(function () use ($account, $date, $quote, $user, $details) {
            $document = DummyInvoice::create([
                'issued_on' => $date->toDateString(), 'issued_by' => $user->id,
                'distributor_id' => $account->distributor->id, 'customer_id' => $account->customer?->id,
                'bill_to' => $account->name(), 'reference' => $details['reference'], 'note' => $details['note'],
                'discount_percent' => $quote['discount_percent'], 'total' => $quote['totals']['total'],
                'items' => $quote['lines'],
                'print_snapshot' => InvoicePrintDetails::snapshot($account, false) + ['prepared_by' => $user->name, 'totals' => $quote['totals']],
            ]);
            // The independent primary key avoids racing another writer or reserving a real invoice number.
            $document->number = sprintf('DMY-%s-%04d', $date->format('ym'), $document->id);
            $document->save();
            $this->log('Saved dummy invoice', $document->number.' for '.$document->bill_to);

            return $document;
        });
    }
}
