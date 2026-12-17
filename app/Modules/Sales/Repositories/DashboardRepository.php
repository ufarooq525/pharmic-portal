<?php

namespace App\Modules\Sales\Repositories;

use App\Modules\Billing\Repositories\InvoiceLineRepository;
use App\Modules\Billing\Repositories\InvoiceRepository;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Distribution\Repositories\SalaryRepository;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use App\Modules\Ledger\Repositories\LedgerRepository;
use App\Modules\Payroll\Repositories\IncentiveRepository;
use App\Modules\Payroll\Repositories\PayrollRepository;
use App\Modules\Sales\Models\SaleLine;
use App\Support\Period;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Everything the owner needs to close the month and decide what to do next, in one place:
 * what is still missing, what changed against last month, where the money comes from,
 * what stock will run out, and what is owed in tax and incentive.
 */
class DashboardRepository
{
    public const LOW_STOCK_MONTHS = 1.5;

    /** @var array<string, array> */
    private array $stockMemo = [];

    public function __construct(
        private readonly LedgerRepository $ledger,
        private readonly InvoiceRepository $invoices,
        private readonly PayrollRepository $payroll,
        private readonly IncentiveRepository $incentives,
        private readonly InvoiceLineRepository $invoiceLines,
        private readonly ProfitRepository $profit,
        private readonly InventoryRepository $inventory,
    ) {}

    /**
     * The money side of the month: owed, received, invoiced, invoices issued and (when asked for)
     * net payroll. Not cached, because it changes with every payment and invoice.
     *
     * @return array{outstanding: float, received: float, invoiced: float, invoices: int, invoicesTotal: float, payroll: ?float}
     */
    public function money(CarbonImmutable $period, ?array $scope, bool $withPayroll): array
    {
        $ledger = collect($this->ledger->month($period, $scope));
        $issued = $this->invoices->issuedSummary($period, $scope);

        return [
            'outstanding' => $ledger->sum('balance'),
            // Still to collect: only what accounts owe (an account in credit doesn't reduce it).
            'toCollect' => $ledger->sum(fn ($r) => max(0, $r['balance'])),
            'received' => $ledger->sum('received'),
            'invoiced' => $ledger->sum('invoiced'),
            'invoices' => $issued['count'],
            'invoicesTotal' => $issued['total'],
            'payroll' => $withPayroll ? collect($this->payroll->month($period))->sum('net') : null,
        ];
    }

    /** What a blocked file's first failed check means, in the checklist's words. */
    private const FAILED_CHECK = [
        'period' => 'Wrong period in file',
        'distributor' => 'Wrong distributor',
        'totals' => 'Totals don\'t match',
        'format' => 'Different format',
    ];

    /** Distributors the viewer may see; null for all. */
    private ?array $scope = null;

    /** @var array{distributor: ?int, product: ?int, rep: ?int} Filters picked on the dashboard. */
    private array $filters = ['distributor' => null, 'product' => null, 'rep' => null];

    /**
     * @param  list<int>|null  $scope
     * @param  array{distributor?: ?int, product?: ?int, rep?: ?int}  $filters
     */
    public function for(CarbonImmutable $period, ?array $scope = null, array $filters = []): array
    {
        $this->scope = $scope;
        $this->filters = array_merge($this->filters, array_intersect_key($filters, $this->filters));

        // Cached per month, scope and filters; any upload, confirm, invoice or stock change (new or edited) produces a new key.
        $stamp = implode('|', [Import::max('updated_at'), json_encode(DB::table('invoices')->selectRaw('MAX(id) AS id, MAX(updated_at) AS at')->first()), json_encode(DB::table('stock_movements')->selectRaw('MAX(id) AS id, MAX(updated_at) AS at')->first()), json_encode(DB::table('customer_medical_rep')->selectRaw('MAX(updated_at) AS at, COUNT(*) AS n')->first()), DB::table('product_rates')->max('updated_at'), json_encode($scope), json_encode($this->filters)]);

        return Cache::remember('dashboard:month-files:'.$period->format('Y-m').':'.md5($stamp), now()->addMinutes(10), fn () => $this->build($period));
    }

    /** Sale lines limited to the viewer's distributors and the dashboard filters. */
    private function sales()
    {
        return SaleLine::query()
            ->when($this->scope, fn ($q, $ids) => $q->whereIn('sale_lines.distributor_id', $ids))
            ->when($this->filters['distributor'], fn ($q, $id) => $q->where('sale_lines.distributor_id', $id))
            ->when($this->filters['product'], fn ($q, $id) => $q->where('sale_lines.product_id', $id))
            ->when($this->filters['rep'], fn ($q, $id) => $q->creditedTo($id));
    }

    /** File checks cover the whole working month even when sales are filtered. */
    private function distributors()
    {
        return Distributor::query()->sendsFiles()
            ->when($this->scope !== null, fn ($q) => $q->whereIn('id', $this->scope));
    }

    private function build(CarbonImmutable $period): array
    {
        $previous = $period->subMonth();
        $now = $this->totals($period);
        $before = $this->totals($previous);

        return [
            'totals' => $now,
            'deltas' => collect($now)->map(fn ($v, $k) => ($before[$k] ?? 0) > 0 ? ($v - $before[$k]) / $before[$k] * 100 : null)->all(),
            'hasPrevious' => $before['value_exfp'] > 0,
            'checklist' => $this->checklist($period),
            'actions' => $this->actions($period),
            'trend' => $this->trend($period),
            'byDistributor' => $this->byDistributor($period),
            'byRep' => $this->byRep($period),
            'byProduct' => $this->byProduct($period),
            'topCustomers' => $this->topCustomers($period),
            'stock' => $this->stockCover($period),
            'stockValue' => $this->inventory->stockFor($period)->sum('value_cost'),
            'distributorData' => $this->distributorData($period),
            'filters' => $this->filters,
        ];
    }

    /** The month's figures from issued invoices (less returns and credit notes); customers who bought, from the files. */
    private function totals(CarbonImmutable $period): array
    {
        $row = $this->invoiced($period)->selectRaw('
            COALESCE(SUM(il.units), 0) AS units, COALESCE(SUM(il.bonus), 0) AS bonus_units,
            COALESCE(SUM(il.units * il.exfp_price), 0) AS value_exfp, COALESCE(SUM(il.value), 0) AS value_tp,
            COALESCE(SUM(il.units * (il.exfp_price - il.cost_price)), 0) AS gross_profit,
            COALESCE(SUM(il.bonus * il.cost_price), 0) AS bonus_cost,
            COALESCE(SUM(il.sales_tax), 0) AS sales_tax, COALESCE(SUM(il.withholding_tax), 0) AS withholding_tax,
            COALESCE(SUM('.InvoiceLineRepository::EARNED.'), 0) AS incentive')->first();

        return array_map('floatval', (array) $row)
            + ['customers' => (float) $this->sales()->whereDate('period', $period)->distinct()->count('customer_id')];
    }

    /** The company's own sales: the month's invoice lines within the viewer's scope and the dashboard filters. */
    private function invoiced(CarbonImmutable $from, ?CarbonImmutable $to = null)
    {
        return $this->invoiceLines->sold($from, $to, $this->incentiveFilters());
    }

    /** One row per distributor: has this month's file arrived, and where is it in the flow. */
    private function checklist(CarbonImmutable $period): array
    {
        $imports = Import::whereDate('period', $period)->when($this->scope, fn ($q, $ids) => $q->whereIn('distributor_id', $ids))->latest('id')->get(['id', 'distributor_id', 'status', 'checks'])->unique('distributor_id')->keyBy('distributor_id');

        return $this->distributors()->orderBy('name')->get(['id', 'name', 'city'])->map(function (Distributor $d) use ($imports) {
            $import = $imports->get($d->id);
            $failed = $import?->status === ImportStatus::Blocked ? collect($import->checks)->firstWhere('ok', false) : null;
            [$label, $tone] = match (true) {
                $import === null => ['File not received', 'mute'],
                $failed !== null => [self::FAILED_CHECK[$failed['key'] ?? ''] ?? $import->status->label(), 'bad'],
                default => [$import->status->label(), $import->status->tone()],
            };

            return ['name' => $d->name, 'city' => $d->city, 'label' => $label, 'tone' => $tone, 'import_id' => $import?->id, 'distributor_id' => $d->id];
        })->all();
    }

    /** What someone has to do before the month can close, most urgent first: [what, detail, cta, tone, url]. */
    private function actions(CarbonImmutable $period): array
    {
        $actions = [];
        $q = ['period' => $period->format('Y-m')];
        $month = $period->format('F');
        $pending = Import::whereDate('period', $period)->where('status', '!=', ImportStatus::Confirmed)->when($this->scope, fn ($q, $ids) => $q->whereIn('distributor_id', $ids))
            ->with('distributor:id,name')->get(['id', 'distributor_id', 'status', 'checks', 'customers']);
        $unmapped = ImportRow::whereIn('import_id', $pending->pluck('id'))->whereNull('product_id')
            ->toBase()->selectRaw('import_id, COUNT(DISTINCT product_name) AS names')->groupBy('import_id')->pluck('names', 'import_id');

        foreach ($pending->sortBy(fn ($i) => $i->status === ImportStatus::Blocked ? 0 : 1) as $i) {
            $failed = collect($i->checks)->firstWhere('ok', false);
            $names = (int) ($unmapped[$i->id] ?? 0);

            $actions[] = $i->status === ImportStatus::Blocked
                ? ['what' => "{$i->distributor->name} file", 'detail' => $failed['message'] ?? 'The file failed a check.', 'cta' => 'Open file', 'tone' => 'bad', 'url' => route('imports.show', $i)]
                : ['what' => "{$i->distributor->name} file", 'detail' => ($names ? $names.' product '.str('name')->plural($names).' not linked yet; ' : 'Uploaded; ').count($i->customers).' customers waiting for review', 'cta' => 'Review import', 'tone' => 'warn', 'url' => route('imports.show', $i)];
        }

        // Files not received yet: one item for all of them, naming each.
        $missing = $this->distributors()->whereDoesntHave('imports', fn ($w) => $w->whereDate('period', $period))->orderBy('name')->get(['id', 'name']);
        if ($missing->count() === 1) {
            $d = $missing->first();
            $actions[] = ['what' => "{$d->name} file", 'detail' => "No file received yet for {$month}", 'cta' => 'Upload', 'tone' => 'mute', 'url' => route('imports.index', $q + ['distributor' => $d->id])];
        } elseif ($missing->isNotEmpty()) {
            $actions[] = ['what' => "{$missing->count()} files not received for {$month}", 'detail' => $missing->pluck('name')->join(', '),
                'cta' => 'Upload', 'tone' => 'mute', 'url' => route('imports.index', $q)];
        }

        $noRep = (int) $this->incentives->unassigned($period, $this->incentiveFilters())->invoices;
        if ($noRep) {
            $actions[] = ['what' => 'Invoice lines without a medical rep', 'detail' => "{$noRep} {$month} ".($noRep === 1 ? 'invoice has' : 'invoices have').' unassigned products', 'cta' => 'Invoices', 'tone' => 'warn', 'url' => route('invoices.index', $q)];
        }

        // The distributors' customers that still need an MR: one row, opening the list already filtered.
        $needRep = $this->distributorData($period)['needRep'];
        if ($needRep) {
            $actions[] = ['what' => "{$needRep} distributor ".str('customer')->plural($needRep).' need a medical rep', 'detail' => 'Customers from the '.$month.' files with no MR yet', 'cta' => 'Assign', 'tone' => 'warn', 'url' => route('customers.distributor.index', $q + ['status' => 'needs_rep', 'distributor' => 0])];
        }

        // Medical reps missing set-up (base salary or phone): payroll and WhatsApp payslips need both (M12).
        if (auth()->user()?->can('reps.view') && $this->scope === null) {
            $rates = app(SalaryRepository::class)->rates(CarbonImmutable::today());
            $reps = MedicalRep::where('is_active', true)->orderBy('name')->get(['id', 'name', 'base_salary', 'phone'])
                ->filter(fn ($r) => ! (float) $rates->get($r->id, $r->base_salary) || blank($r->phone));
            if ($reps->isNotEmpty()) {
                $noSalary = $reps->filter(fn ($r) => ! (float) $rates->get($r->id, $r->base_salary))->count();
                $noPhone = $reps->filter(fn ($r) => blank($r->phone))->count();
                $actions[] = ['what' => $reps->count().' medical '.str('rep')->plural($reps->count()).' not fully set up',
                    'detail' => collect([$noSalary ? "{$noSalary} without a gross salary" : null, $noPhone ? "{$noPhone} without a phone number" : null])->filter()->join(', ').'. Payroll needs both.',
                    'cta' => 'Medical reps', 'tone' => 'warn', 'url' => route('reps.index')];
            }
        }

        // Stock: one row for every product that needs reordering, with their names under it.
        $low = collect($this->stockCover($period))->where('level', '!=', 'ok');
        if ($low->isNotEmpty()) {
            $actions[] = ['what' => $low->count().' '.($low->count() === 1 ? 'product needs' : 'products need').' reordering',
                'detail' => $low->map(fn ($s) => $s['name'].($s['level'] === 'out' ? ' (out of stock)' : ' ('.fmt_num($s['closing']).' left)'))->join(', '),
                'cta' => 'Inventory', 'tone' => $low->contains('level', 'out') ? 'bad' : 'warn', 'url' => route('inventory.index', $q)];
        }

        return $actions;
    }

    /** Use the same dated, signed lines as Reports → Summary. Never include pre-launch months. */
    public function invoiceMonths(CarbonImmutable $period, ?array $scope): array
    {
        $end = $period->startOfMonth();
        $first = $end->subMonths(5)->max(CarbonImmutable::parse(config('pharmic.go_live'))->startOfMonth());
        if ($first->gt($end)) {
            return [];
        }

        $lines = $this->invoiceLines->between($first, $end->endOfMonth(), ['scope' => $scope]);
        $rows = $this->profit->invoiceMonths($lines);
        $result = [];
        for ($date = $first; $date->lte($end); $date = $date->addMonth()) {
            $key = $date->format('Y-m');
            $row = $rows[$key] ?? null;
            $result[] = [
                'month' => $key, 'label' => $date->format('M'), 'name' => $date->format('F Y'),
                'documents' => (int) ($row['documents'] ?? 0), 'value' => round((float) ($row['value_tp'] ?? 0), 2),
                'gross_tp' => $row['gross_tp'] ?? null, 'discount' => $row['discount'] ?? null,
                'cost' => empty($row['missing_cost']) ? ($row['cost'] ?? null) : null,
                'value_exfp' => empty($row['missing_rate']) ? ($row['value_exfp'] ?? null) : null,
                'profit' => $row['profit'] ?? null, 'margin' => $row['margin'] ?? null,
                'flagged' => (int) ($row['flagged'] ?? 0),
            ];
        }

        return $result;
    }

    /** Invoiced sales at trade price for the six months up to the selected one. Months without invoices show as zero. */
    private function trend(CarbonImmutable $period): array
    {
        $from = $period->subMonths(5);
        $rows = $this->invoiced($from, $period)->selectRaw('i.period, SUM(il.value) AS value')->groupBy('i.period')->get()
            ->keyBy(fn ($r) => substr((string) $r->period, 0, 7));

        return collect(range(0, 5))->map(function ($i) use ($from, $rows) {
            $month = $from->addMonths($i);

            return ['label' => $month->format('M'), 'month' => $month->format('Y-m'), 'value' => (float) ($rows[$month->format('Y-m')]->value ?? 0)];
        })->all();
    }

    /** Invoiced to each distributor (direct customers together under "Direct sales"). */
    private function byDistributor(CarbonImmutable $period): array
    {
        return $this->invoiced($period)->join('distributors', 'distributors.id', '=', 'i.distributor_id')
            ->selectRaw('distributors.name, SUM(il.units * il.exfp_price) AS value, SUM(il.units) AS units, COUNT(DISTINCT CASE WHEN i.kind = \'invoice\' THEN i.id END) AS invoices')
            ->groupBy('distributors.id', 'distributors.name')->orderByDesc('value')->get()
            ->map(fn ($r) => ['label' => $r->name, 'value' => (float) $r->value, 'display' => fmt_rs($r->value), 'sub' => fmt_num($r->units).' units · '.$r->invoices.' '.str('invoice')->plural($r->invoices)])->all();
    }

    /** Sales invoiced and incentive earned by each rep, from the month's invoices. */
    private function byRep(CarbonImmutable $period): array
    {
        $byRep = $this->incentives->byRep($period, $this->incentiveFilters());
        $rows = MedicalRep::with('territory:id,name')->findMany($byRep->keys())
            ->map(fn ($m) => ['name' => $m->name, 'territory' => $m->territory->name, 'value' => (float) $byRep[$m->id]->sales, 'incentive' => (float) $byRep[$m->id]->incentive])
            ->sortByDesc('value')->values()->all();

        return ['rows' => $rows, 'waiting' => (float) $this->incentives->unassigned($period, $this->incentiveFilters())->incentive];
    }

    /** The dashboard's scope and filters, for the invoice-based incentive. */
    private function incentiveFilters(): array
    {
        return ['scope' => $this->scope] + $this->filters;
    }

    private function byProduct(CarbonImmutable $period): array
    {
        return $this->invoiced($period)->join('products', 'products.id', '=', 'il.product_id')
            ->selectRaw('products.name, SUM(il.units) AS units, SUM(il.bonus) AS bonus, SUM(il.units * il.exfp_price) AS value')
            ->groupBy('products.id', 'products.name')->orderByDesc('units')->get()
            ->map(fn ($r) => ['label' => $r->name, 'value' => (float) $r->units, 'display' => fmt_num($r->units), 'sub' => '+ '.fmt_num($r->bonus).' bonus · '.fmt_rs($r->value)])->all();
    }

    /** The distributors' customer-wise files for the month, in brief: what they sold on, to how many customers, how many still need an MR. */
    private function distributorData(CarbonImmutable $period): array
    {
        $files = DB::table('sale_lines as sl')->whereDate('sl.period', $period)->whereNull('sl.invoice_id')
            ->when($this->scope, fn ($q, $ids) => $q->whereIn('sl.distributor_id', $ids));
        $row = (clone $files)->selectRaw('COALESCE(SUM(sl.value_tp), 0) AS sold_on, COUNT(DISTINCT sl.customer_id) AS customers')->first();
        $needRep = (clone $files)->whereNotIn('sl.customer_id', DB::table('customer_medical_rep')->select('customer_id'))->distinct()->count('sl.customer_id');

        return ['soldOn' => (float) $row->sold_on, 'customers' => (int) $row->customers, 'needRep' => (int) $needRep];
    }

    /** The biggest buyers, as the distributors' files report them (to verify, not for stock or pay). */
    private function topCustomers(CarbonImmutable $period): array
    {
        return $this->sales()->whereNull('sale_lines.invoice_id')->whereDate('period', $period)
            ->join('customers', 'customers.id', '=', 'sale_lines.customer_id')
            ->join('distributors', 'distributors.id', '=', 'sale_lines.distributor_id')
            ->toBase()->selectRaw('customers.name, customers.area, distributors.name AS distributor, SUM(sale_lines.units) AS units, SUM(sale_lines.value_tp) AS value')
            ->groupBy('customers.id', 'customers.name', 'customers.area', 'distributors.name')->orderByDesc('value')->limit(8)->get()
            ->map(fn ($r) => (array) $r)->all();
    }

    /**
     * Closing stock and how long it lasts at the recent pace (average units out per month over the
     * last three months that had sales). This is the reorder signal.
     */
    private function stockCover(CarbonImmutable $period): array
    {
        return $this->stockMemo[$period->format('Y-m')] ??= (function () use ($period) {
            $end = Period::end($period);
            $from = Period::start($period->subMonths(2));

            $rows = DB::table('stock_movements')->selectRaw("product_id,
                SUM(CASE WHEN moved_on <= ? THEN units ELSE 0 END) AS closing,
                SUM(CASE WHEN moved_on >= ? AND moved_on <= ? AND type IN ('sale', 'return') THEN -units ELSE 0 END) AS out_3m,
                COUNT(DISTINCT CASE WHEN moved_on >= ? AND moved_on <= ? AND type = 'sale' THEN SUBSTR(moved_on, 1, 7) END) AS sale_months", [$end, $from, $end, $from, $end])
                ->groupBy('product_id')->get()->keyBy('product_id');

            return Product::where('is_active', true)->orderBy('name')->get(['id', 'name'])->map(function (Product $p) use ($rows) {
                $r = $rows->get($p->id);
                $closing = (float) ($r->closing ?? 0);
                $monthly = $r && $r->sale_months > 0 ? (float) $r->out_3m / max(1, min(3, (int) $r->sale_months)) : 0;
                $cover = $monthly > 0 ? $closing / $monthly : null;
                $level = $closing <= 0 ? 'out' : ($cover !== null && $cover < self::LOW_STOCK_MONTHS ? 'low' : 'ok');

                return ['name' => $p->name, 'closing' => $closing, 'monthly' => $monthly, 'cover' => $cover, 'level' => $level];
            })->sortBy(fn ($s) => $s['cover'] ?? PHP_INT_MAX)->values()->all();
        })();
    }
}
