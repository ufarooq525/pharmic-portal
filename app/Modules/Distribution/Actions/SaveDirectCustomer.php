<?php

namespace App\Modules\Distribution\Actions;

use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Ledger\Support\Account;
use App\Support\Actions\Action;
use DomainException;

/**
 * Adds or edits one of the company's own customers (invoiced directly, not through a distributor).
 * They belong to the built-in "Direct sales" account; its medical rep earns incentive on
 * their invoices like on any customer's sales.
 */
class SaveDirectCustomer extends Action
{
    public function __construct(private readonly AssignCustomerRep $assign) {}

    /**
     * @param  array{name: string, area: ?string, code: ?string, phone: ?string}  $data
     */
    public function handle(array $data, ?int $repId, ?Customer $customer = null, ?float $opening = null): Customer
    {
        $direct = Distributor::direct();
        if ($customer && $customer->distributor_id !== $direct->id) {
            throw new DomainException('Only direct customers can be edited here; a distributor’s customers come from its monthly file.');
        }

        $key = Customer::matchKey($data['code'] ?? null, $data['name'], $data['area'] ?? null);
        $taken = Customer::where('distributor_id', $direct->id)->where('match_key', $key)->when($customer, fn ($q) => $q->whereKeyNot($customer->id))->exists();
        if ($taken) {
            throw new DomainException('A direct customer with that '.(($data['code'] ?? null) ? 'code' : 'name and area').' already exists.');
        }

        $saved = $this->transaction(function () use ($data, $repId, $customer, $direct, $key, $opening) {
            if ($customer) {
                $customer = Customer::lockForUpdate()->findOrFail($customer->id);
                PreserveCustomerName::run($customer, $data['name'], $data['area'] ?? null);
            }
            $attributes = ['code' => $data['code'] ?? null, 'name' => $data['name'], 'area' => $data['area'] ?? null, 'phone' => $data['phone'] ?? null, 'match_key' => $key];
            $month = now()->startOfMonth()->toDateString();
            $saved = $customer
                ? tap($customer)->update($attributes)
                : Customer::create($attributes + ['distributor_id' => $direct->id, 'first_seen' => $month, 'last_seen' => $month, 'opening_balance' => 0]);
            SaveAccountOpening::run($saved, $opening);
            if ($customer === null || $repId !== null) {
                $this->assign->handle($saved, $repId);
            }

            return $saved;
        });

        Account::forget();
        $this->log($customer ? 'Changed direct customer' : 'Added direct customer', $saved->name.($saved->area ? ", {$saved->area}" : ''));

        return $saved;
    }
}
