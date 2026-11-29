<?php

namespace App\Modules\Imports\Actions;

use App\Models\User;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Imports\Models\Import;
use App\Support\Actions\Action;
use DomainException;

/**
 * Corrects a customer's name, code or area as read from the file. Its lines move with it; what was
 * read is kept with the customer the first time it is changed. On confirming, the register uses the
 * corrected details.
 */
class EditImportCustomer extends Action
{
    /** @param array{name: string, code: ?string, area: ?string} $data */
    public function handle(Import $import, int $index, array $data, User $user): void
    {
        RecheckImportTotals::ensureEditable($import);
        $customers = $import->customers;
        $was = $customers[$index] ?? throw new DomainException('That customer is not in this file.');

        $now = ['name' => trim($data['name']), 'code' => filled($data['code'] ?? null) ? trim($data['code']) : null, 'area' => filled($data['area'] ?? null) ? trim($data['area']) : null];
        $oldKey = Customer::matchKey($was['code'] ?? null, $was['name'], $was['area'] ?? null);
        $newKey = Customer::matchKey($now['code'], $now['name'], $now['area']);

        if ($now == ['name' => $was['name'], 'code' => $was['code'] ?? null, 'area' => $was['area'] ?? null]) {
            return;
        }

        // Two customers of one file that end up the same would merge their lines without anyone deciding to.
        foreach ($customers as $i => $other) {
            if ($i !== $index && Customer::matchKey($other['code'] ?? null, $other['name'], $other['area'] ?? null) === $newKey) {
                throw new DomainException("{$other['name']} in this file already has that ".($now['code'] ? 'code' : 'name and area').'.');
            }
        }

        $this->transaction(function () use ($import, $customers, $index, $was, $now, $oldKey, $user) {
            $read = $was['original'] ?? ['name' => $was['name'], 'code' => $was['code'] ?? null, 'area' => $was['area'] ?? null];
            // Put back exactly as read: no longer a correction.
            $customers[$index] = $now == $read
                ? array_diff_key(array_merge($was, $now), ['original' => 1, 'edited_by' => 1])
                : array_merge($was, $now, ['original' => $read, 'edited_by' => $user->id]);
            $import->update(['customers' => $customers]);

            $ids = $import->rows()->get(['id', 'customer_code', 'customer_name', 'area'])
                ->filter(fn ($r) => Customer::matchKey($r->customer_code, $r->customer_name, $r->area) === $oldKey)->pluck('id');
            $import->rows()->whereIn('id', $ids)->update(['customer_code' => $now['code'], 'customer_name' => $now['name'], 'area' => $now['area']]);
        });

        $describe = fn (array $c) => $c['name'].($c['code'] ?? null ? ' (code '.$c['code'].')' : '').($c['area'] ?? null ? ', '.$c['area'] : '');
        $this->log('Corrected import customer', "{$import->distributor->name}, {$import->period->format('F Y')}: {$describe($was)} → {$describe($now)}");
    }
}
