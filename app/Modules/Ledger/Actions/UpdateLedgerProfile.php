<?php

namespace App\Modules\Ledger\Actions;

use App\Modules\Ledger\Support\Account;
use App\Support\Actions\Action;

class UpdateLedgerProfile extends Action
{
    public function handle(Account $account, array $categories, bool $active): void
    {
        $this->transaction(function () use ($account, $categories, $active) {
            $model = $account->customer ?? $account->distributor;
            $model->ledger_categories = $categories;
            $model->ledger_active = $active;
            $model->save();
            $this->log('Changed ledger profile', $account->key().' '.$account->name().' · '.($active ? 'Active' : 'Inactive'));
        });
    }
}
