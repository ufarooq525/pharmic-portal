<?php

namespace App\Modules\Imports\Actions;

use App\Models\User;
use App\Modules\Distribution\Actions\AssignCustomerRep;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Imports\Models\Import;
use App\Support\Actions\Action;
use DomainException;

/**
 * Gives a customer of a file its medical rep while the file is reviewed. A customer already in the
 * register gets the rep straight away, as on the Customers page. A new customer keeps the choice with
 * the file: confirming adds it to the register with that rep, so its lines are credited to the rep.
 */
class SetImportCustomerRep extends Action
{
    public function __construct(private readonly AssignCustomerRep $assign) {}

    public function handle(Import $import, int $index, ?int $repId, User $user): void
    {
        RecheckImportTotals::ensureEditable($import);
        $customers = $import->customers;
        $c = $customers[$index] ?? throw new DomainException('That customer is not in this file.');

        $known = Customer::where('distributor_id', $import->distributor_id)
            ->where('match_key', Customer::matchKey($c['code'] ?? null, $c['name'], $c['area'] ?? null))->first();

        if ($known) {
            $this->assign->handle($known, $repId);

            return;
        }

        if (($c['rep_id'] ?? null) === $repId) {
            return;
        }

        $customers[$index] = $repId ? array_merge($c, ['rep_id' => $repId]) : array_diff_key($c, ['rep_id' => 1]);
        $import->update(['customers' => $customers]);

        $this->log('Chose rep for new customer', "{$import->distributor->name}, {$import->period->format('F Y')}: {$c['name']}: "
            .($repId ? MedicalRep::whereKey($repId)->value('name').' (given on confirming)' : 'no rep'));
    }
}
