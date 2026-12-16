<?php

namespace App\Modules\Distribution\Actions;

use App\Models\User;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\MedicalRep;
use App\Support\Actions\Action;
use DomainException;

class UndoCustomerAssignment extends Action
{
    public function __construct(private readonly AssignCustomerRep $assign) {}

    public function handle(User $user, array $previous, int $assigned): void
    {
        $this->transaction(function () use ($user, $previous, $assigned) {
            $customers = Customer::whereKey(array_keys($previous))->orderBy('id')->lockForUpdate()
                ->with('medicalReps')->get();
            $ids = array_unique(array_filter($previous));
            if ($customers->count() !== count($previous) || MedicalRep::whereKey($ids)->count() !== count($ids)) {
                throw new DomainException('The register has changed. Refresh to check the current assignments.');
            }
            foreach ($customers as $customer) {
                abort_unless($user->canSeeDistributor($customer->distributor_id), 403);
                if ($customer->medicalReps->first()?->id !== $assigned) {
                    throw new DomainException('A rep has changed since you assigned the group. Nothing was restored.');
                }
            }
            foreach ($customers as $customer) {
                $this->assign->handle($customer, $previous[$customer->id]);
            }
            $this->log('Undid bulk assignment', $customers->count().' customers');
        });
    }
}
