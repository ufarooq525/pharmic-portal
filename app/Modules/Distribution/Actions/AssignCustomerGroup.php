<?php

namespace App\Modules\Distribution\Actions;

use App\Models\User;
use App\Modules\Distribution\Models\Customer;
use App\Support\Actions\Action;

class AssignCustomerGroup extends Action
{
    public function __construct(private readonly AssignCustomerRep $assign) {}

    /** Return only changed assignments, with the previous rep for each customer. */
    public function handle(User $user, array $ids, int $rep): array
    {
        return $this->transaction(function () use ($user, $ids, $rep) {
            $customers = Customer::whereKey($ids)->orderBy('id')->lockForUpdate()->with('medicalReps')->get()
                ->filter(fn ($c) => $user->canSeeDistributor($c->distributor_id));
            abort_if($customers->isEmpty(), 403);
            $previous = [];
            foreach ($customers as $customer) {
                $before = $customer->medicalReps->first()?->id;
                if ($before !== $rep) {
                    $previous[$customer->id] = $before;
                    $this->assign->handle($customer, $rep);
                }
            }

            return $previous;
        });
    }
}
