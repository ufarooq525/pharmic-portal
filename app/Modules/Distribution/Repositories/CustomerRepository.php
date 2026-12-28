<?php

namespace App\Modules\Distribution\Repositories;

use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Distribution\Enums\CustomerFilter;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Support\DistributorDiscount;
use App\Support\Period;
use App\Support\PerPage;
use App\Support\Repositories\Repository;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerRepository extends Repository
{
    protected function model(): string
    {
        return Customer::class;
    }

    /** Search, distributor and medical rep filters shared by the list, the totals and the pill counts. */
    public function base(?array $distributorIds, ?int $distributorId, string $search, ?int $repId = null, ?CarbonImmutable $period = null): Builder
    {
        return $this->scopeToDistributors($this->query(), $distributorIds)
            ->when($distributorId, fn (Builder $q) => $q->where('distributor_id', $distributorId))
            ->when($repId, fn (Builder $q) => $q->where(fn ($customer) => $customer
                ->whereHas('medicalReps', fn ($r) => $r->whereKey($repId))
                ->orWhereExists(ProductRepRepository::links($period?->endOfMonth() ?? CarbonImmutable::today())->whereColumn('p.customer_id', 'customers.id')->where('p.medical_rep_id', $repId))
                ->orWhereHas('saleLines', fn ($lines) => $lines->whereDate('period', $period)->where('credited_rep_id', $repId))))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->matchingName("%{$search}%")->orWhere('area', 'like', "%{$search}%")->orWhere('code', $search)->orWhereLike('phone', "%{$search}%")));
    }

    /** Older bookmarks have no register. Preserve explicit direct links and direct-only installations. */
    public function isDirectRegister(Request $request, int $directId): bool
    {
        if ($request->routeIs('customers.direct.index', 'customers.distributor.index')) {
            return $request->routeIs('customers.direct.index');
        }
        if ($request->query('register') === 'distributor') {
            return false;
        }
        if ($request->query('register') === 'direct' || $request->query('add') === 'direct' || $request->filled('edit_direct')) {
            return true;
        }
        $visible = $this->base($request->user()->visibleDistributorIds(), null, '');
        if ($request->integer('focus')) {
            return $visible->whereKey($request->integer('focus'))->where('distributor_id', $directId)->exists();
        }
        if ($request->integer('distributor')) {
            return $request->integer('distributor') === $directId;
        }

        return $request->user()->canSeeDistributor($directId)
            && ! (clone $visible)->where('distributor_id', '!=', $directId)->exists()
            && $visible->where('distributor_id', $directId)->exists();
    }

    public function filter(Builder $query, CustomerFilter $filter, CarbonImmutable $period): Builder
    {
        return match ($filter) {
            CustomerFilter::Active => $query->whereDate('last_seen', '>=', $period),
            CustomerFilter::New => $query->whereDate('first_seen', $period),
            CustomerFilter::NeedsRep => $query->doesntHave('medicalReps'),
            CustomerFilter::NoPurchase => $query->whereDate('last_seen', '<', $period)->whereDate('last_seen', '>=', $period->subMonths(2)),
            CustomerFilter::Inactive => $query->whereDate('last_seen', '<', $period->subMonths(2)),
            CustomerFilter::All => $query,
        };
    }

    /** @return array<string, int> filter value => count */
    public function counts(Builder $base, CarbonImmutable $period): array
    {
        return collect(CustomerFilter::cases())->mapWithKeys(fn (CustomerFilter $f) => [$f->value => $this->filter(clone $base, $f, $period)->count()])->all();
    }

    /**
     * The paginated list with distributor, reps and this month's units, bonus, value and taxes (optionally
     * for one product), all eager-loaded. A print (?print=1) or an export gets every row on one page.
     */
    public function list(Builder $base, CustomerFilter $filter, CarbonImmutable $period, int $perPage = 30, ?int $productId = null, bool $all = false, bool $byArea = false, ?int $repId = null): LengthAwarePaginator
    {
        $month = fn ($q) => $q->whereDate('period', $period)->when($repId, fn ($lines) => $lines->creditedTo($repId))->when($productId, fn ($p) => $p->where('product_id', $productId));

        return $this->filter(clone $base, $filter, $period)
            ->with(['distributor:id,name', 'medicalReps:id,name,territory_id', 'medicalReps.territory:id,name'])
            ->withSum(['saleLines as month_units' => $month], 'units')
            ->withSum(['saleLines as month_bonus' => $month], 'bonus_units')
            ->withSum(['saleLines as month_value' => $month], 'value_tp')
            ->addSelect(['month_discount' => $month(SaleLine::query()->whereColumn('customer_id', 'customers.id')->whereNotNull('import_id'))->selectRaw(DistributorDiscount::sumSql())])
            ->withSum(['saleLines as month_sales_tax' => $month], 'sales_tax')
            ->withSum(['saleLines as month_wht' => $month], 'withholding_tax')
            ->when($byArea, fn ($q) => $q->orderBy('area'))->orderBy('name')->orderBy('id')->paginate($all ? 100000 : PerPage::resolve('page', $perPage))->withQueryString();
    }

    /** Most recent issued direct invoice, for customers on the current page. */
    public function lastInvoices(int $directId, array $ids): array
    {
        return DB::table('invoices')->where('distributor_id', $directId)->whereIn('customer_id', $ids)
            ->where('kind', InvoiceKind::Invoice)->where('status', InvoiceStatus::Issued)
            ->groupBy('customer_id')->selectRaw('customer_id, MAX(COALESCE(issued_on, period)) AS last_date')
            ->pluck('last_date', 'customer_id')->all();
    }

    /** The ids of every customer in the list (all pages), for "Select all matching". */
    public function matchingIds(Builder $base, CustomerFilter $filter, CarbonImmutable $period): array
    {
        return $this->filter(clone $base, $filter, $period)->pluck('customers.id')->all();
    }

    /** The month's totals for every customer in the list (all pages), optionally for one product. */
    public function totals(Builder $base, CustomerFilter $filter, CarbonImmutable $period, ?int $productId = null, ?int $repId = null): object
    {
        $ids = $this->filter(clone $base, $filter, $period)->select('customers.id');

        return SaleLine::query()->whereIn('customer_id', $ids)->whereDate('period', $period)
            ->when($repId, fn ($lines) => $lines->creditedTo($repId))->toBase()
            ->when($productId, fn ($q) => $q->where('product_id', $productId))
            ->selectRaw(DistributorDiscount::sumSql().' AS discount')
            // Our own invoices (no distributor file): the direct share on All customers.
            ->selectRaw('COALESCE(SUM(CASE WHEN import_id IS NULL THEN value_tp ELSE 0 END), 0) AS direct_value')
            ->selectRaw('COALESCE(SUM(units), 0) AS units, COALESCE(SUM(bonus_units), 0) AS bonus, COALESCE(SUM(value_tp), 0) AS value, COALESCE(SUM(sales_tax), 0) AS sales_tax, COALESCE(SUM(withholding_tax), 0) AS wht')
            ->first();
    }

    /** Customers with confirmed sales in a month, among some distributors. */
    public function boughtIn(CarbonImmutable $period, array $distributorIds): Collection
    {
        $ids = DB::table('sale_lines')->whereBetween('period', [Period::start($period), Period::end($period)])->distinct()->pluck('customer_id');

        return $this->query()->whereIn('id', $ids)->whereIn('distributor_id', $distributorIds)->orderBy('name')->get();
    }
}
