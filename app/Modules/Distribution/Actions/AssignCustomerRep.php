<?php

namespace App\Modules\Distribution\Actions;

use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\MedicalRep;
use App\Support\Actions\Action;

/** A customer belongs to one medical rep, who gets all of its sales and incentive. Null removes the rep. */
class AssignCustomerRep extends Action
{
    public function handle(Customer $customer, ?int $repId): void
    {
        $customer->medicalReps()->sync($repId ? [$repId => ['share_percent' => 100]] : []);
        $this->log('Assigned rep', $customer->name.': '.($repId ? MedicalRep::whereKey($repId)->value('name') : 'no rep'));
    }
}
