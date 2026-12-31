<?php

namespace App\Modules\Ledger\Repositories;

use App\Modules\Distribution\Repositories\ProductRepRepository;
use App\Modules\Distribution\Repositories\ProductSalesmanRepository;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class AccountDirectory
{
    public function __construct(private readonly ProductSalesmanRepository $salesmen) {}

    /**
     * Who looks after each direct customer today: the customer's medical rep, then any other rep set for some of its
     * products, and the salesmen assigned to its products. Keyed by customer id; names joined for the table.
     *
     * @return array<int, array{reps: list<string>, salesmen: list<string>}>
     */
    public function people(array $customerIds): array
    {
        if (! $customerIds) {
            return [];
        }
        $today = CarbonImmutable::today();
        $people = array_fill_keys($customerIds, ['reps' => [], 'salesmen' => []]);
        DB::table('customer_medical_rep as c')->join('medical_reps as mr', 'mr.id', '=', 'c.medical_rep_id')
            ->whereIn('c.customer_id', $customerIds)->orderBy('mr.name')->get(['c.customer_id', 'mr.name'])
            ->each(function ($r) use (&$people) {
                $people[$r->customer_id]['reps'][] = $r->name;
            });
        ProductRepRepository::links($today)->whereIn('p.customer_id', $customerIds)
            ->join('medical_reps as mr', 'mr.id', '=', 'p.medical_rep_id')->select(['p.customer_id', 'mr.name'])->distinct()->orderBy('mr.name')->get()
            ->each(function ($r) use (&$people) {
                if (! in_array($r->name, $people[$r->customer_id]['reps'], true)) {
                    $people[$r->customer_id]['reps'][] = $r->name.' (some products)';
                }
            });
        $salesmen = [];
        foreach ($this->salesmen->timelines($customerIds, $today) as $key => $timeline) {
            if ($user = ProductSalesmanRepository::on($timeline, $today->toDateString())) {
                $salesmen[(int) strtok($key, ':')][$user] = true;
            }
        }
        $names = DB::table('users')->whereIn('id', collect($salesmen)->flatMap(fn ($ids) => array_keys($ids))->unique()->all())->pluck('name', 'id');
        foreach ($salesmen as $customer => $ids) {
            $people[$customer]['salesmen'] = collect(array_keys($ids))->map(fn ($id) => $names[$id] ?? null)->filter()->sort()->values()->all();
        }

        return $people;
    }

    public function visibleDirectId(?array $allowed): ?int
    {
        return DB::table('distributors')->where('is_direct', true)->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))->value('id');
    }

    /** Legacy links can point at the Direct sales group. It has no shared statement. */
    public function isDirectGroup(string $key, ?array $allowed): bool
    {
        return str_starts_with($key, 'd:') && DB::table('distributors')->where('is_direct', true)
            ->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))
            ->where('id', (int) substr($key, 2))->exists();
    }

    /** Only billable accounts. Distributor file customers belong to the distributor's book. */
    private function positions(?array $allowed): Builder
    {
        $distributors = DB::table('distributors')->where('is_direct', false)
            ->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))
            ->selectRaw("id AS owner_id, 0 AS client_id, 'distributor' AS account_type, name, NULL AS code, phone, city, opening_balance, ledger_active, ledger_categories, created_at");
        $customers = DB::table('customers as c')->join('distributors as d', 'd.id', '=', 'c.distributor_id')
            ->where('d.is_direct', true)->when($allowed !== null, fn ($q) => $q->whereIn('d.id', $allowed))
            ->selectRaw("d.id, c.id, 'customer', c.name, c.code, c.phone, c.area, c.opening_balance, c.ledger_active, c.ledger_categories, c.created_at");

        // Invoice totals already include taxes, signed returns and credit notes. No imported sales.
        $bills = DB::table('invoices as i')->join('distributors as d', 'd.id', '=', 'i.distributor_id')
            ->when($allowed !== null, fn ($q) => $q->whereIn('d.id', $allowed))
            ->selectRaw('i.distributor_id AS owner_id, CASE WHEN d.is_direct THEN i.customer_id ELSE 0 END AS client_id, i.total AS amount, i.issued_on AS posted');
        $credits = DB::table('payments')->when($allowed !== null, fn ($q) => $q->whereIn('distributor_id', $allowed))
            ->selectRaw('distributor_id, COALESCE(customer_id, 0), -amount, paid_on');
        $movement = DB::query()->fromSub($bills->unionAll($credits), 'entries')
            ->groupBy('owner_id', 'client_id')
            ->selectRaw('owner_id, client_id, SUM(amount) AS movement, MAX(posted) AS latest');

        $accounts = DB::query()->fromSub($distributors->unionAll($customers), 'a')
            ->leftJoinSub($movement, 'm', fn ($join) => $join->on('a.owner_id', '=', 'm.owner_id')->on('a.client_id', '=', 'm.client_id'))
            ->selectRaw('a.*, m.latest, ROUND(a.opening_balance + COALESCE(m.movement, 0), 2) AS balance');

        return DB::query()->fromSub($accounts, 'positions');
    }

    /**
     * Today's balance of every billable account, keyed like Account::key() ("d:5", "c:82"): the same
     * figure as the accounts list. Positive is owed to us, negative is paid in advance.
     *
     * @return array<string, float>
     */
    public function balances(?array $allowed): array
    {
        return $this->positions($allowed)->get(['account_type', 'owner_id', 'client_id', 'balance'])
            ->mapWithKeys(fn ($row) => [($row->account_type === 'customer' ? 'c:'.$row->client_id : 'd:'.$row->owner_id) => (float) $row->balance])
            ->all();
    }

    /** Reuse the ledger position, including advances, for just the displayed direct customers. */
    public function customerBalances(int $directId, array $ids): array
    {
        return $this->positions([$directId])->where('account_type', 'customer')
            ->whereIn('client_id', $ids)->pluck('balance', 'client_id')->all();
    }

    public function summary(?array $allowed, ?string $type = null, ?string $area = null): object
    {
        return $this->positions($allowed)->when($type, fn ($q) => $q->where('account_type', $type))
            ->when($area, fn ($q) => $q->where('city', $area))->selectRaw('COUNT(*) AS accounts,
            COUNT(CASE WHEN balance > 0 THEN 1 END) AS outstanding,
            COUNT(CASE WHEN balance < 0 THEN 1 END) AS advance,
            COUNT(CASE WHEN balance = 0 THEN 1 END) AS settled,
            SUM(CASE WHEN balance > 0 THEN balance ELSE 0 END) AS due')->first();
    }

    /**
     * The cities (distributors) and areas (direct customers) in use, for the area filter.
     *
     * @return list<string>
     */
    public function areas(?array $allowed, ?string $type = null): array
    {
        return $this->positions($allowed)->when($type, fn ($q) => $q->where('account_type', $type))
            ->whereNotNull('city')->where('city', '!=', '')->distinct()->orderBy('city')->pluck('city')->all();
    }

    public function page(?array $allowed, array $filters, int $perPage): LengthAwarePaginator
    {
        $query = $this->positions($allowed);
        if (($term = trim($filters['search'] ?? '')) !== '') {
            $query->where(function ($q) use ($term) {
                foreach (['name', 'code', 'phone', 'city'] as $field) {
                    $q->orWhereLike($field, '%'.$term.'%');
                }
                if (preg_match('/^([dc]):(\d+)$/i', $term, $match)) {
                    $direct = strtolower($match[1]) === 'c';
                    $q->orWhere(['account_type' => $direct ? 'customer' : 'distributor',
                        $direct ? 'client_id' : 'owner_id' => (int) $match[2]]);
                }
            });
        }
        if ($filters['type'] ?? null) {
            $query->where('account_type', $filters['type']);
        }
        if ($filters['area'] ?? null) {
            $query->where('city', $filters['area']);
        }
        if ($filters['category'] ?? null) {
            $query->whereJsonContains('ledger_categories', $filters['category']);
        }
        if ($filters['status'] ?? null) {
            $query->where('ledger_active', $filters['status'] === 'active');
        }
        if ($filters['balance'] ?? null) {
            $query->where('balance', ['outstanding' => '>', 'advance' => '<', 'settled' => '='][$filters['balance']], 0);
        }
        $sort = $filters['sort'] ?? 'balance';
        if ($sort === 'latest') {
            $query->orderByRaw('latest IS NULL');
        }

        return $query->orderBy($sort, $filters['direction'] ?? ($sort === 'name' ? 'asc' : 'desc'))
            ->orderBy('owner_id')->orderBy('client_id')->paginate($perPage)->withQueryString()
            ->through(function ($row) {
                $row->key = $row->client_id ? 'c:'.$row->client_id : 'd:'.$row->owner_id;
                $row->categories = json_decode($row->ledger_categories ?? '[]', true);

                return $row;
            });
    }
}
