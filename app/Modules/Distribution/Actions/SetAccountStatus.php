<?php

namespace App\Modules\Distribution\Actions;

use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Ledger\Support\Account;
use App\Support\Actions\Action;

class SetAccountStatus extends Action
{
    public function handle(Customer|Distributor $model, bool $active): void
    {
        abort_if($model instanceof Distributor ? $model->is_direct : ! $model->distributor->is_direct, 404);
        $this->transaction(function () use ($model, $active) {
            $model->update(['ledger_active' => $active]);
            $this->log($active ? 'Reactivated account' : 'Marked account inactive',
                ($model instanceof Customer ? 'c:' : 'd:').$model->id.' '.$model->name);
        });
        Account::forget();
    }
}
