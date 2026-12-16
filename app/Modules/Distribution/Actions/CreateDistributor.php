<?php

namespace App\Modules\Distribution\Actions;

use App\Modules\Distribution\Enums\BonusSource;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Ledger\Support\Account;
use App\Support\Actions\Action;

class CreateDistributor extends Action
{
    public function handle(array $details, ?float $opening): Distributor
    {
        $distributor = $this->transaction(function () use ($details, $opening) {
            $model = Distributor::create($details + ['bonus_source' => BonusSource::File, 'opening_balance' => 0]);
            SaveAccountOpening::run($model, $opening);
            $this->log('Added distributor', $model->name.' · '.$model->city);

            return $model;
        });
        Account::forget();

        return $distributor;
    }
}
