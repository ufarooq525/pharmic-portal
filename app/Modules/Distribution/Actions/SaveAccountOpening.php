<?php

namespace App\Modules\Distribution\Actions;

use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;

/** Called inside the profile transaction. Omitted amounts leave the existing opening untouched. */
class SaveAccountOpening extends Action
{
    public function handle(Customer|Distributor $model, ?float $amount): void
    {
        if ($amount === null) {
            return;
        }
        $before = (float) $model->getAttribute('opening_balance');
        if (round($before, 2) === $amount) {
            return;
        }
        MonthLock::assertOpenFrom('2000-01-01', 'opening balances');
        $model->update(['opening_balance' => $amount]);
        $this->log('Changed opening balance', ($model instanceof Customer ? 'c:' : 'd:').$model->id.' '.$model->name
            .' · '.fmt_rs($before, 2).' → '.fmt_rs($amount, 2));
    }
}
