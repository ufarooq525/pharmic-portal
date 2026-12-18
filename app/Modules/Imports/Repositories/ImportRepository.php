<?php

namespace App\Modules\Imports\Repositories;

use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use App\Support\Repositories\Repository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class ImportRepository extends Repository
{
    protected function model(): string
    {
        return Import::class;
    }

    /** The latest file per distributor for a month, keyed by distributor id. */
    public function latestPerDistributor(CarbonImmutable $period): Collection
    {
        return $this->query()->whereDate('period', $period)->latest('id')->get()->unique('distributor_id')->keyBy('distributor_id');
    }

    /** A pending replacement does not supersede the posted file until confirmed. */
    public function filesForMonth(CarbonImmutable $period, array $visibleIds): Collection
    {
        return $this->query()->whereIn('distributor_id', $visibleIds)
            ->whereDate('period', $period)->latest('id')->get();
    }

    /** Only the files index spans months. Use report dates, even for a late upload. */
    public function fileMonths(array $visibleIds): Collection
    {
        return $this->query()->toBase()->whereIn('distributor_id', $visibleIds)
            ->selectRaw('SUBSTR(period, 1, 7) as sales_month, COUNT(DISTINCT distributor_id) as received,
                COUNT(DISTINCT CASE WHEN status = ? THEN distributor_id END) as confirmed', [ImportStatus::Confirmed->value])
            ->groupByRaw('SUBSTR(period, 1, 7)')->orderByDesc('sales_month')->get()->keyBy('sales_month');
    }

    public function recentFiles(array $visibleIds): Collection
    {
        return $this->query()->with('distributor:id,name')->whereIn('distributor_id', $visibleIds)
            ->latest('id')->take(6)->get(['id', 'distributor_id', 'period', 'status', 'created_at']);
    }

    public function latestFor(int $distributorId): ?Import
    {
        return $this->query()->where('distributor_id', $distributorId)->latest('period')->latest('id')
            ->first(['id', 'period', 'status', 'layout', 'distributor_in_file', 'original_name', 'created_at']);
    }

    /** Distributors whose file for the month is not confirmed yet (the badge in the sidebar). */
    public function unconfirmedCount(CarbonImmutable $period, int $distributors): int
    {
        return max(0, $distributors - $this->query()->whereDate('period', $period)->where('status', ImportStatus::Confirmed)->distinct()->count('distributor_id'));
    }

    /** The next file of the month someone has to look at: needs review first, then wrong files, oldest first. */
    public function nextForReview(CarbonImmutable $period, ?array $scope): ?Import
    {
        return $this->query()->whereDate('period', $period)->where('status', '!=', ImportStatus::Confirmed)
            ->when($scope, fn ($q, $ids) => $q->whereIn('distributor_id', $ids))
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [ImportStatus::NeedsReview->value])
            ->oldest('id')->first(['id']);
    }
}
