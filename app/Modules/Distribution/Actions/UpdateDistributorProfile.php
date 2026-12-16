<?php

namespace App\Modules\Distribution\Actions;

use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Repositories\DistributorRepository;
use App\Modules\Ledger\Support\Account;
use App\Support\Actions\Action;

class UpdateDistributorProfile extends Action
{
    public function __construct(private readonly DistributorRepository $distributors) {}

    public function handle(Distributor $distributor, array $data, ?float $opening = null): Distributor
    {
        $this->transaction(function () use ($distributor, $data, $opening) {
            $this->distributors->update($distributor, $data);
            SaveAccountOpening::run($distributor, $opening);
        });
        Account::forget();
        $this->log('Changed distributor profile', "{$distributor->name}: format ".($distributor->layout?->label() ?? 'not set').', bonus: '.$distributor->bonus_source->label());

        return $distributor;
    }
}
