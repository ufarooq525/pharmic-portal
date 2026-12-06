<?php

namespace App\Modules\Distribution\Repositories;

use App\Modules\Distribution\Models\Distributor;
use App\Support\Repositories\Repository;
use Illuminate\Database\Eloquent\Collection;

class DistributorRepository extends Repository
{
    protected function model(): string
    {
        return Distributor::class;
    }

    /** Distributors a user may see, by name. @param list<int>|null $ids */
    /**
     * Distributors the user may see. The built-in "Direct sales" account is left out unless asked for:
     * it sends no monthly file, so the file screens don't list it.
     */
    public function visible(?array $ids, array $columns = ['*'], bool $withDirect = false): Collection
    {
        return $this->scopeToDistributors($this->query(), $ids, 'id')->when(! $withDirect, fn ($q) => $q->sendsFiles())
            ->orderBy('is_direct')->orderBy('name')->get($columns);
    }

    /** With counts for the Distributors & formats tab. */
    public function withCounts(?array $ids): Collection
    {
        return $this->scopeToDistributors($this->query(), $ids, 'id')->sendsFiles()->withCount(['aliases', 'customers', 'imports'])->orderBy('name')->get();
    }
}
