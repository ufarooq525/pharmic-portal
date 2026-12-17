<?php

namespace App\Modules\Distribution\Repositories;

use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Distribution\Models\Territory;
use App\Support\Repositories\Repository;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;

class MedicalRepRepository extends Repository
{
    protected function model(): string
    {
        return MedicalRep::class;
    }

    public function lock(int $id): MedicalRep
    {
        return MedicalRep::query()->lockForUpdate()->findOrFail($id);
    }

    public function withTerritory(bool $activeOnly = false): Collection
    {
        return $this->query()->with('territory:id,name')->when($activeOnly, fn ($q) => $q->where('is_active', true))->orderBy('name')->get();
    }

    public function territories(): Collection
    {
        return Territory::orderBy('name')->get(['id', 'name']);
    }

    /** Active reps for a picker: id and name. */
    public function active(): Collection
    {
        return $this->query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }

    /** customer id => that customer's medical rep, for the customers given. @param list<int> $customerIds */
    public function repOfCustomers(array $customerIds): BaseCollection
    {
        return DB::table('customer_medical_rep')->whereIn('customer_id', $customerIds)->pluck('medical_rep_id', 'customer_id');
    }

    /** rep id => number of customers linked, in one grouped query. */
    public function customerCounts(): BaseCollection
    {
        $pairs = DB::table('customer_medical_rep')->select('customer_id', 'medical_rep_id')
            ->union(ProductRepRepository::links(CarbonImmutable::today()));

        return DB::query()->fromSub($pairs, 'links')->groupBy('medical_rep_id')->selectRaw('medical_rep_id, COUNT(*) AS n')->pluck('n', 'medical_rep_id');
    }
}
