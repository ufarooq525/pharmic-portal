<?php

namespace App\Modules\Ledger\Actions;

use App\Models\User;
use App\Modules\Ledger\Models\CashChallan;
use App\Support\Actions\Action;
use DomainException;

/** The office has counted the cash: it leaves the salesman's balance. */
class ReceiveCashChallan extends Action
{
    public function handle(CashChallan $challan, User $actor): void
    {
        $this->transaction(function () use ($challan, $actor) {
            $challan = CashChallan::query()->lockForUpdate()->findOrFail($challan->id);
            if ($challan->isReceived()) {
                throw new DomainException("{$challan->number} was already marked received.");
            }
            $challan->update(['received_by' => $actor->id, 'received_at' => now()]);
            $this->log('Received cash challan', "{$challan->number}: ".fmt_rs($challan->amount, 2));
        });
    }
}
