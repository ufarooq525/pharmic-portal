<?php

namespace App\Modules\Access\Repositories;

use App\Models\User;
use App\Modules\Access\Models\ActivityLog;
use App\Support\Repositories\Repository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ActivityLogRepository extends Repository
{
    protected function model(): string
    {
        return ActivityLog::class;
    }

    /** Newest first, filtered by action, person and a date range (inclusive). */
    public function latest(?string $action, ?int $userId = null, ?string $from = null, ?string $to = null, int $perPage = 50): LengthAwarePaginator
    {
        return $this->paginate($perPage, fn ($q) => $q->with('user:id,name')
            ->when($action, fn ($w) => $w->where('action', $action))
            ->when($userId, fn ($w) => $w->where('user_id', $userId))
            ->when($from, fn ($w) => $w->whereDate('created_at', '>=', $from))
            ->when($to, fn ($w) => $w->whereDate('created_at', '<=', $to))
            ->latest('id'));
    }

    /** People who appear in the log, for the "Person" filter. @return Collection<int, string> id => name */
    public function people(): Collection
    {
        return User::whereIn('id', $this->query()->whereNotNull('user_id')->distinct()->select('user_id'))->orderBy('name')->pluck('name', 'id');
    }

    public function actions(): Collection
    {
        return $this->query()->distinct()->orderBy('action')->pluck('action');
    }
}
