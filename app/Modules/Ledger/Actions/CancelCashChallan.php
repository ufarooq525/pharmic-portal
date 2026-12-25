<?php

namespace App\Modules\Ledger\Actions;

use App\Modules\Ledger\Models\CashChallan;
use App\Support\Actions\Action;
use DomainException;

/** Takes an open challan back: its payments return to the salesman's loose cash. */
class CancelCashChallan extends Action
{
    public function handle(CashChallan $challan): void
    {
        $this->transaction(function () use ($challan) {
            $challan = CashChallan::query()->lockForUpdate()->findOrFail($challan->id);
            if ($challan->isReceived()) {
                throw new DomainException("{$challan->number} is already received and can't be cancelled.");
            }
            $challan->payments()->update(['cash_challan_id' => null]);
            $challan->delete();
            $this->log('Cancelled cash challan', "{$challan->number}: ".fmt_rs($challan->amount, 2));
        });
    }
}
