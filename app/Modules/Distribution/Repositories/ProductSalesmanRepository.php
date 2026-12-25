<?php

namespace App\Modules\Distribution\Repositories;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProductSalesmanRepository
{
    /** Active logins with the Salesman role. */
    public function active(): Collection
    {
        return User::where('is_active', true)->whereHas('role', fn ($role) => $role->where('name', 'Salesman'))
            ->orderBy('name')->get(['id', 'name']);
    }

    public function history(int $customer): Collection
    {
        return DB::table('customer_product_salesmen as s')->leftJoin('users as u', 'u.id', '=', 's.user_id')
            ->where('s.customer_id', $customer)->orderByDesc('s.starts_on')
            ->get(['s.product_id', 's.starts_on', 'u.name'])->groupBy('product_id');
    }

    /**
     * Each customer and product's assignments up to the day, oldest first, keyed "customer:product".
     *
     * @return array<string, list<array{0: string, 1: ?int}>>
     */
    public function timelines(array $customerIds, CarbonImmutable $day): array
    {
        $timelines = [];
        DB::table('customer_product_salesmen')->whereIn('customer_id', $customerIds)
            ->where('starts_on', '<', $day->addDay()->toDateString())->orderBy('starts_on')
            ->get(['customer_id', 'product_id', 'starts_on', 'user_id'])
            ->each(function ($row) use (&$timelines) {
                $timelines[$row->customer_id.':'.$row->product_id][] = [substr($row->starts_on, 0, 10), $row->user_id];
            });

        return $timelines;
    }

    /** The salesman on a date from one timeline. A later entry replaces an earlier one; null ends it. */
    public static function on(array $timeline, string $date): ?int
    {
        $salesman = null;
        foreach ($timeline as [$starts, $user]) {
            if ($starts > $date) {
                break;
            }
            $salesman = $user;
        }

        return $salesman;
    }
}
