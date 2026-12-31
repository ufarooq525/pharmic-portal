<?php

namespace App\Modules\Sales\Repositories;

use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Repositories\InvoiceLineRepository;
use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Ledger\Models\Payment;
use App\Modules\Ledger\Support\Account;
use App\Modules\Payroll\Repositories\IncentiveRepository;
use App\Modules\Payroll\Support\IncentiveBasis;
use App\Modules\Sales\Enums\ReportType;
use App\Modules\Sales\Enums\StockMovementType;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Models\StockMovement;
use App\Modules\Sales\Support\DistributorDiscount;
use App\Modules\Sales\Support\ReportRange;
use App\Modules\Sales\Support\ReportTable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Every report returns the same shape, so one Blade view and one CSV export serve them all:
 *   columns: [key => [label, kind]]   kind: text | num | money | pct
 *   rows:    list of [key => value]
 *   totals:  [key => value] (only for summable columns)
 *   kpis:    optional [label => [value, note]] shown above the table
 *
 * Sales figures come from the company's own invoices (less returns and credit notes; transfers out are
 * not sales), dated by the invoice date. Customer-wise comes from the distributors' files, kept for checking.
 */
class ReportRepository
{
    private const SUMS = 'COUNT(DISTINCT CASE WHEN i.kind = \'invoice\' THEN i.id END) AS invoices,
        COALESCE(SUM(il.units), 0) AS units, COALESCE(SUM(il.bonus), 0) AS bonus, COALESCE(SUM(il.value), 0) AS value_tp,
        COALESCE(SUM(il.sales_tax), 0) AS sales_tax, COALESCE(SUM(il.withholding_tax), 0) AS withholding_tax, COALESCE(SUM(il.total), 0) AS gross';

    public function __construct(
        private readonly InvoiceLineRepository $invoiceLines,
        private readonly ProfitRepository $profit,
        private readonly IncentiveRepository $incentives,
    ) {}

    /**
     * @param  CarbonImmutable|ReportRange  $when  a month, or any range
     * @param  array{account?: ?string, distributor?: ?int, product?: ?int, rep?: ?int, scope?: ?list<int>}  $filters
     */
    public function build(ReportType $type, CarbonImmutable|ReportRange $when, array $filters): array
    {
        $range = $when instanceof ReportRange ? $when
            : ReportRange::fromRequest(Request::create('/', 'GET', ['range' => 'custom', 'from' => $when->startOfMonth()->toDateString(), 'to' => $when->endOfMonth()->toDateString()]), $when);
        if (! empty($filters['distributor']) && empty($filters['account'])) {
            $filters['account'] = 'd:'.$filters['distributor'];
        }
        $lines = fn () => $this->invoiceLines->between($range->from, $range->to, $filters);

        return match ($type) {
            ReportType::Summary => $this->summary($lines(), $range, $filters),
            ReportType::Profit => $this->profit->build($lines(), $filters, $this->files($range, $filters)),
            ReportType::Sales => $this->sales($lines()),
            ReportType::Accounts => $this->accounts($lines()),
            ReportType::Incentive => $this->incentive($range, $filters),
            ReportType::Months => $this->months($lines()),
            ReportType::Invoices => $this->invoices($lines()),
            ReportType::Bonus => $this->bonus($lines()),
            ReportType::Taxes => $this->taxes($lines()),
            ReportType::Aging => $this->aging($range, $filters),
            ReportType::Stock => $this->stock($range, $filters),
            ReportType::Customers => $this->customers($range, $filters),
        };
    }

    /**
     * The distributors' confirmed customer-wise file lines for the file months in the dates (a month's
     * file counts from its 1st). A direct customer has no file lines.
     */
    private function files(ReportRange $range, array $filters): QueryBuilder
    {
        [$kind, $id] = array_pad(explode(':', (string) ($filters['account'] ?? ''), 2), 2, null);

        return DB::table('sale_lines as sl')->whereNull('sl.invoice_id')->whereNotNull('sl.import_id')
            ->where('sl.period', '>=', $range->from->startOfMonth()->toDateString())
            ->where('sl.period', '<', $range->to->addDay()->toDateString())
            ->when(isset($filters['scope']), fn ($q) => $q->whereIn('sl.distributor_id', $filters['scope']))
            ->when($kind === 'd', fn ($q) => $q->where('sl.distributor_id', (int) $id))
            ->when($kind === 'c', fn ($q) => $q->whereRaw('1 = 0'))
            ->when($filters['product'] ?? null, fn ($q, $product) => $q->where('sl.product_id', $product))
            ->when($filters['rep'] ?? null, fn ($q, $rep) => $q->whereRaw(ProfitRepository::FILE_REP.' = ?', [$rep]));
    }

    /**
     * One line per kind of document (invoices, returns, credit notes); the totals row is the net. Above it, the
     * sales total (direct customers + distributor customers less 10%), as on the Profit report.
     */
    private function summary(QueryBuilder $lines, ReportRange $range, array $filters): array
    {
        $byKind = (clone $lines)->groupBy('i.kind')
            ->selectRaw('i.kind, COUNT(DISTINCT i.id) AS docs, COALESCE(SUM(il.units), 0) AS units, COALESCE(SUM(il.bonus), 0) AS bonus,
                COALESCE(SUM(il.value), 0) AS value_tp, COALESCE(SUM(il.sales_tax), 0) AS sales_tax, COALESCE(SUM(il.withholding_tax), 0) AS withholding_tax,
                COALESCE(SUM(il.total), 0) AS gross, COALESCE(SUM('.InvoiceLineRepository::EARNED.'), 0) AS incentive')->get()->keyBy('kind');

        $rows = collect([InvoiceKind::Invoice, InvoiceKind::ReturnInvoice, InvoiceKind::CreditNote])->map(fn (InvoiceKind $k) => [
            'document' => match ($k) {
                InvoiceKind::Invoice => 'Invoices', InvoiceKind::ReturnInvoice => 'Return invoices', default => 'Credit notes (cancellations)'
            },
            'docs' => (int) ($byKind[$k->value]->docs ?? 0),
        ] + array_map('floatval', array_diff_key((array) ($byKind[$k->value] ?? []), ['kind' => 1, 'docs' => 1, 'incentive' => 1]) + ['units' => 0, 'bonus' => 0, 'value_tp' => 0, 'sales_tax' => 0, 'withholding_tax' => 0, 'gross' => 0]));

        $table = ReportTable::make([
            'document' => ['', 'text'], 'docs' => ['Count', 'num'], 'units' => ['Units', 'num'], 'bonus' => ['Bonus', 'num'],
            'value_tp' => ['Sales at trade price', 'money'], 'sales_tax' => ['Sales tax', 'money'], 'withholding_tax' => ['WHT', 'money'], 'gross' => ['Invoiced incl. taxes', 'money'],
        ], $rows, ['docs' => fn () => null]);
        $table['totalsLabel'] = 'Net';
        $sales = $this->profit->build(clone $lines, ['group' => 'month'] + array_diff_key($filters, ['channel' => 1, 'group' => 1]), $this->files($range, $filters));
        $table['channels'] = $sales['channels'];

        // Money in during the same dates: payments and claims of the chosen customer (not split by product or rep).
        $paid = empty($filters['product']) && empty($filters['rep']) ? (float) Payment::query()
            ->whereBetween('paid_on', [$range->from->toDateString(), $range->to->toDateString()])
            ->when($filters['scope'] ?? null, fn ($q, $ids) => $q->whereIn('distributor_id', $ids))
            ->when($filters['account'] ?? null, function ($q, $key) {
                InvoiceLineRepository::forAccount($q->getQuery(), $key, 'payments');
            })
            ->sum('amount') : null;

        $table['kpis'] = [
            'Sales total' => [$sales['totals']['value_tp'], 'Direct customers + distributor customers less '.DistributorDiscount::PERCENT.'%'],
            'Invoiced at trade price' => [$table['totals']['value_tp'], fmt_num($table['totals']['units']).' units + '.fmt_num($table['totals']['bonus']).' bonus, incl. shipments to distributors'],
            'Invoiced incl. taxes' => [$table['totals']['gross'], fmt_num($rows[0]['docs']).' '.str('invoice')->plural($rows[0]['docs'])],
            'Payments and claims received' => [$paid, $paid === null ? 'not split by product or rep' : 'in these dates'],
            'Medical rep incentive' => [round(($incentive = $this->incentives->between($range->from, $range->to, $filters))->sum('incentive'), 2),
                (IncentiveBasis::packsFrom()?->lte($range->to) ? 'incentive % on these invoices + per pack from '.IncentiveBasis::packsFrom()->format('M Y') : 'on these invoices')
                    .($incentive->sum('target_incentive') > 0 ? ' + target bonus' : '')],
        ];

        return $table;
    }

    /** Per product: units, bonus, value, cost and margin. Profit is net trade value less billed cost. */
    private function sales(QueryBuilder $lines): array
    {
        $rows = $lines->join('products', 'products.id', '=', 'il.product_id')
            ->selectRaw('products.name AS product, SUM(il.units) AS units, SUM(il.bonus) AS bonus,
                SUM(il.units * il.exfp_price) AS value_exfp, SUM(il.value) AS value_tp,
                SUM(il.units * il.cost_price) AS cost, SUM(il.value - il.units * il.cost_price) AS profit')
            ->groupBy('products.id', 'products.name')->orderByDesc('value_tp')->get()
            ->map(fn ($r) => (array) $r + ['margin' => $r->value_tp > 0 ? $r->profit / $r->value_tp * 100 : null]);

        return ReportTable::make([
            'product' => ['Product', 'text'], 'units' => ['Units', 'num'], 'bonus' => ['Bonus', 'num'], 'value_exfp' => ['Value Ex-FP', 'money'],
            'value_tp' => ['Sales at trade price', 'money'], 'cost' => ['Cost', 'money'], 'profit' => ['Profit', 'money'], 'margin' => ['Margin', 'pct'],
        ], $rows, ['margin' => fn ($t) => $t['value_tp'] > 0 ? $t['profit'] / $t['value_tp'] * 100 : null]);
    }

    /** Per customer (each distributor, each direct customer), biggest first, with their share of the total. */
    private function accounts(QueryBuilder $lines): array
    {
        $rows = $lines->join('distributors as d', 'd.id', '=', 'i.distributor_id')->leftJoin('customers as c', 'c.id', '=', 'i.customer_id')
            ->groupBy('i.distributor_id', 'i.customer_id', 'd.name', 'd.city', 'c.name', 'c.area')
            ->selectRaw('i.distributor_id, i.customer_id, d.name AS d_name, d.city, c.name AS c_name, c.area, '.self::SUMS)
            ->orderByDesc('value_tp')->get();
        $total = (float) $rows->sum('value_tp');

        return ReportTable::make([
            'customer' => ['Customer', 'text'], 'kind' => ['Type', 'text'], 'place' => ['Area', 'text'], 'invoices' => ['Invoices', 'num'],
            'units' => ['Units', 'num'], 'bonus' => ['Bonus', 'num'], 'value_tp' => ['Sales at trade price', 'money'],
            'sales_tax' => ['Sales tax', 'money'], 'withholding_tax' => ['WHT', 'money'], 'gross' => ['Invoiced incl. taxes', 'money'], 'share' => ['Share', 'pct'],
        ], $rows->map(fn ($r) => [
            'customer' => $r->c_name ?? $r->d_name, 'kind' => $r->customer_id ? 'Direct customer' : 'Distributor', 'place' => $r->area ?? $r->city,
            'share' => $total ? $r->value_tp / $total * 100 : null,
        ] + array_intersect_key((array) $r, array_flip(['invoices', 'units', 'bonus', 'value_tp', 'sales_tax', 'withholding_tax', 'gross']))),
            ['share' => fn () => $total ? 100 : null]);
    }

    /**
     * Per medical rep: what they sold and the incentive they earned; lines with no rep shown separately. Months
     * before the per-pack start pay on invoices; from it, on packs from direct invoices and distributor files.
     */
    private function incentive(ReportRange $range, array $filters): array
    {
        $byRep = $this->incentives->between($range->from, $range->to, $filters);
        $keep = fn ($r) => array_intersect_key((array) $r, array_flip(['invoices', 'units', 'bonus', 'value_tp', 'sales', 'percent_incentive', 'pack_incentive', 'target_incentive', 'incentive']));

        $rows = MedicalRep::with('territory:id,name')->findMany($byRep->keys()->filter())->sortByDesc(fn ($m) => $byRep[$m->id]->incentive)
            ->map(fn ($m) => ['rep' => $m->name, 'territory' => $m->territory?->name] + $keep($byRep[$m->id]))->values();

        $none = $byRep->get(0);
        if (! ($filters['rep'] ?? null) && $none && ((float) $none->units != 0 || (float) $none->bonus != 0 || (int) $none->invoices > 0)) {
            $rows->push(['rep' => 'No medical rep chosen', 'territory' => '–'] + $keep($none));
        }
        $perPack = IncentiveBasis::packsFrom() !== null && IncentiveBasis::packsFrom()->lte($range->to);
        $target = $byRep->sum('target_incentive') > 0;

        // When the incentive has more than one part (per pack, target bonus), show each part before the total.
        $parts = ($perPack || $target ? ['percent_incentive' => ['Incentive %', 'money']] : [])
            + ($perPack ? ['pack_incentive' => ['Per pack', 'money']] : [])
            + ($target ? ['target_incentive' => ['Target bonus', 'money']] : []);

        return ReportTable::make([
            'rep' => ['Medical rep', 'text'], 'territory' => ['Territory', 'text'], 'invoices' => ['Invoices', 'num'],
            'units' => ['Units invoiced', 'num'], 'bonus' => ['Bonus', 'num'], 'value_tp' => ['Sales at trade price', 'money'],
            'sales' => ['Sales invoiced (Ex-FP)', 'money'],
        ] + $parts + ['incentive' => ['Incentive', 'money']], $rows, [
            // A shared invoice contributes to several rows but is still one document.
            'invoices' => fn () => $this->invoiceLines->between($range->from, $range->to, $filters)
                ->where('i.kind', InvoiceKind::Invoice->value)->distinct()->count('i.id'),
        ]);
    }

    /** One line per month in the dates. */
    private function months(QueryBuilder $lines): array
    {
        $rows = $lines->groupBy('i.period')->selectRaw('i.period, '.self::SUMS)->orderBy('i.period')->get()
            ->map(fn ($r) => ['month' => CarbonImmutable::parse($r->period)->format('F Y')] + array_diff_key((array) $r, ['period' => 1]));

        return ReportTable::make([
            'month' => ['Month', 'text'], 'invoices' => ['Invoices', 'num'], 'units' => ['Units', 'num'], 'bonus' => ['Bonus', 'num'],
            'value_tp' => ['Sales at trade price', 'money'], 'sales_tax' => ['Sales tax', 'money'], 'withholding_tax' => ['WHT', 'money'], 'gross' => ['Invoiced incl. taxes', 'money'],
        ], $rows);
    }

    /** Every invoice, return invoice and credit note in the dates (only the chosen product's lines when one is chosen). */
    private function invoices(QueryBuilder $lines): array
    {
        $rows = $lines->join('distributors as d', 'd.id', '=', 'i.distributor_id')->leftJoin('customers as c', 'c.id', '=', 'i.customer_id')
            ->leftJoin('medical_reps as mr', 'mr.id', '=', DB::raw(InvoiceLineRepository::REP))
            ->groupBy('i.id', 'i.number', 'i.kind', 'i.status', 'i.issued_on', 'i.created_at', 'i.period', 'd.name', 'c.name')
            ->selectRaw('i.number, i.kind, i.status, i.created_at, COALESCE(i.issued_on, i.period) AS dated, COALESCE(c.name, d.name) AS billed_to, GROUP_CONCAT(DISTINCT mr.name) AS rep,
                SUM(il.units) AS units, SUM(il.bonus) AS bonus, SUM(il.discount_amount) AS discount, SUM(il.value) AS value_tp, SUM(il.sales_tax) AS sales_tax, SUM(il.withholding_tax) AS withholding_tax, SUM(il.total) AS gross')
            ->orderBy('dated')->orderBy('i.number')->get()
            ->map(fn ($r) => [
                'date' => CarbonImmutable::parse($r->dated)->format('d-m-Y'), 'number' => $r->number, 'created' => fmt_timestamp($r->created_at),
                'type' => (InvoiceKind::tryFrom($r->kind)?->label() ?? $r->kind).($r->status === 'cancelled' ? ' (cancelled)' : ''),
                'billed_to' => $r->billed_to, 'rep' => $r->rep ?? '',
            ] + array_intersect_key((array) $r, array_flip(['units', 'bonus', 'discount', 'value_tp', 'sales_tax', 'withholding_tax', 'gross'])));

        return ReportTable::make([
            'date' => ['Date', 'text'], 'number' => ['Number', 'text'], 'type' => ['Type', 'text'], 'billed_to' => ['Billed to', 'text'], 'rep' => ['Medical rep', 'text'],
            'units' => ['Units', 'num'], 'bonus' => ['Bonus', 'num'], 'discount' => ['TP discount', 'money'], 'value_tp' => ['Sales at trade price', 'money'],
            'sales_tax' => ['Sales tax', 'money'], 'withholding_tax' => ['WHT', 'money'], 'gross' => ['Total incl. taxes', 'money'],
            'created' => ['Created', 'text'],
        ], $rows);
    }

    /** Every invoice line with bonus units: who it went to, on which invoice, and what it cost. */
    private function bonus(QueryBuilder $lines): array
    {
        $rows = $lines->where('il.bonus', '!=', 0)
            ->join('distributors as d', 'd.id', '=', 'i.distributor_id')
            ->leftJoin('customers as c', 'c.id', '=', 'i.customer_id')
            ->selectRaw('COALESCE(c.name, d.name) AS billed_to, i.number AS invoice, il.product_name AS product, il.units, il.bonus,
                il.bonus * il.cost_price AS cost, il.bonus * il.exfp_price AS value_exfp')
            ->orderBy('i.issued_on')->orderBy('i.number')->get()
            ->map(fn ($r) => (array) $r);

        return ReportTable::make([
            'billed_to' => ['Billed to', 'text'], 'invoice' => ['Invoice', 'text'], 'product' => ['Product', 'text'], 'units' => ['Units', 'num'],
            'bonus' => ['Bonus units', 'num'], 'cost' => ['Bonus at cost', 'money'], 'value_exfp' => ['Bonus at Ex-FP', 'money'],
        ], $rows);
    }

    /** Sales tax and WHT charged, by product and rate. */
    private function taxes(QueryBuilder $lines): array
    {
        $rows = $lines->join('products', 'products.id', '=', 'il.product_id')
            ->selectRaw('products.name AS product, il.sales_tax_rate, il.withholding_tax_rate,
                SUM(il.value) AS value_tp, SUM(il.sales_tax) AS sales_tax, SUM(il.withholding_tax) AS withholding_tax, SUM(il.total) AS gross')
            ->groupBy('products.id', 'products.name', 'il.sales_tax_rate', 'il.withholding_tax_rate')->orderBy('products.name')->get()
            ->map(fn ($r) => (array) $r);

        return ReportTable::make([
            'product' => ['Product', 'text'], 'sales_tax_rate' => ['Sales tax %', 'pct'], 'withholding_tax_rate' => ['WHT %', 'pct'],
            'value_tp' => ['Sales at trade price', 'money'], 'sales_tax' => ['Sales tax', 'money'], 'withholding_tax' => ['WHT', 'money'], 'gross' => ['Invoiced incl. taxes', 'money'],
        ], $rows, ['sales_tax_rate' => fn () => null, 'withholding_tax_rate' => fn () => null]);
    }

    /**
     * What each customer owes on the last day of the dates (never later than today), split by how old it is.
     * Same balance as the Ledger. Money in (payments, claims, returns, credit notes) pays off the oldest
     * first: the opening balance, then the oldest invoices. What is left is aged from each invoice's date.
     */
    private function aging(ReportRange $range, array $filters): array
    {
        $asOf = $range->to->min(CarbonImmutable::today());
        $day = $asOf->toDateString();
        $accounts = Account::all($filters['scope'] ?? null)
            ->when($filters['account'] ?? null, fn ($all, $key) => $all->filter(fn (Account $a) => $a->key() === $key));

        $invoices = Invoice::query()->whereNotNull('distributor_id')->where('kind', '!=', InvoiceKind::TransferOut->value)
            ->whereRaw('COALESCE(issued_on, period) <= ?', [$day])
            ->selectRaw('distributor_id, customer_id, total, COALESCE(issued_on, period) AS dated')->toBase()->get();
        $payments = Payment::query()->where('paid_on', '<=', $day)
            ->groupBy('distributor_id', 'customer_id')->selectRaw('distributor_id, customer_id, SUM(amount) AS amount')->toBase()->get();
        $keyOf = function (object $r) use ($accounts) {
            $c = 'c:'.$r->customer_id;

            return $r->customer_id && $accounts->contains(fn ($a) => $a->key() === $c) ? $c : 'd:'.$r->distributor_id;
        };
        $inv = $invoices->groupBy($keyOf);
        $paid = $payments->groupBy($keyOf)->map(fn ($g) => (float) $g->sum('amount'));

        $rows = $accounts->map(function (Account $a) use ($inv, $paid, $asOf) {
            $docs = $inv[$a->key()] ?? collect();
            $opening = $a->openingBalance();
            $credit = ($paid[$a->key()] ?? 0) + $docs->where('total', '<', 0)->sum(fn ($d) => -(float) $d->total) + max(0, -$opening);
            // Debts oldest first: the opening balance, then each invoice by date.
            $debts = collect($opening > 0 ? [['age' => null, 'amount' => $opening]] : [])
                ->concat($docs->where('total', '>', 0)->sortBy('dated')->map(fn ($d) => ['age' => CarbonImmutable::parse($d->dated)->diffInDays($asOf), 'amount' => (float) $d->total]));
            $row = ['opening' => 0.0, 'd30' => 0.0, 'd60' => 0.0, 'd90' => 0.0, 'over90' => 0.0];
            foreach ($debts as $debt) {
                $left = $debt['amount'] - min($credit, $debt['amount']);
                $credit -= $debt['amount'] - $left;
                if ($left <= 0.004) {
                    continue;
                }
                $bucket = $debt['age'] === null ? 'opening' : ($debt['age'] <= 30 ? 'd30' : ($debt['age'] <= 60 ? 'd60' : ($debt['age'] <= 90 ? 'd90' : 'over90')));
                $row[$bucket] += $left;
            }
            $due = array_sum($row) - $credit;   // credit left over = paid in advance

            return abs($due) < 0.5 ? null : ['customer' => $a->name(), 'kind' => $a->isDirectCustomer() ? 'Direct customer' : 'Distributor'] + $row + ['due' => $due];
        })->filter()->sortByDesc('due')->values();

        $table = ReportTable::make([
            'customer' => ['Customer', 'text'], 'kind' => ['Type', 'text'], 'opening' => ['Opening balance', 'money'],
            'd30' => ['0–30 days', 'money'], 'd60' => ['31–60 days', 'money'], 'd90' => ['61–90 days', 'money'], 'over90' => ['Over 90 days', 'money'],
            'due' => ['Owed in total', 'money'],
        ], $rows);
        $table['note'] = 'Owed on '.$asOf->format('j M Y').'. A minus in "Owed in total" means paid in advance.';

        return $table;
    }

    /** Per product: stock at the start, what came in and went out, and stock at the end of the dates. */
    private function stock(ReportRange $range, array $filters): array
    {
        $from = $range->from->toDateString();
        $to = $range->to->toDateString();
        $sum = fn (string $sql) => "COALESCE(SUM(CASE WHEN $sql THEN units ELSE 0 END), 0)";
        $moves = StockMovement::query()->toBase()
            ->when($filters['product'] ?? null, fn ($q, $id) => $q->where('product_id', $id))
            ->where('moved_on', '<=', $to)->groupBy('product_id')
            ->selectRaw('product_id, '.$sum("moved_on < '$from'").' AS start,
                '.$sum("moved_on >= '$from' AND type = '".StockMovementType::Opening->value."'").' AS opening_added,
                '.$sum("moved_on >= '$from' AND type = '".StockMovementType::Purchase->value."'").' AS received,
                '.$sum("moved_on >= '$from' AND type = '".StockMovementType::Sale->value."'").' AS sold,
                '.$sum("moved_on >= '$from' AND type = '".StockMovementType::Return->value."'").' AS returned,
                '.$sum("moved_on >= '$from' AND type = '".StockMovementType::TransferOut->value."'").' AS transferred,
                '.$sum("moved_on >= '$from' AND type = '".StockMovementType::Adjustment->value."'").' AS adjusted')
            ->get()->keyBy('product_id');

        $rows = Product::query()->when($filters['product'] ?? null, fn ($q, $id) => $q->whereKey($id))->orderBy('name')->get(['id', 'name'])
            ->map(function ($p) use ($moves) {
                $m = $moves[$p->id] ?? null;
                $v = fn ($k) => (float) ($m->{$k} ?? 0);
                $start = $v('start') + $v('opening_added');

                return [
                    'product' => $p->name, 'start' => $start, 'received' => $v('received'), 'returned' => $v('returned'),
                    'sold' => -$v('sold'), 'transferred' => -$v('transferred'), 'adjusted' => $v('adjusted'),
                    'closing' => $start + $v('received') + $v('returned') + $v('sold') + $v('transferred') + $v('adjusted'),
                ];
            })->filter(fn ($r) => array_filter(array_slice($r, 1), fn ($x) => abs($x) > 0.0001))->values();

        $table = ReportTable::make([
            'product' => ['Product', 'text'], 'start' => ['At the start', 'num'], 'received' => ['Received', 'num'], 'returned' => ['Returned in', 'num'],
            'sold' => ['Invoiced out (units + bonus)', 'num'], 'transferred' => ['Transferred out', 'num'], 'adjusted' => ['Corrections', 'num'], 'closing' => ['At the end', 'num'],
        ], $rows);
        $table['note'] = 'Units. "At the start" includes starting stock set on go-live day within these dates.';

        return $table;
    }

    /** Per customer, from the distributors' confirmed files (statistics only: no stock, ledger or pay). */
    private function customers(ReportRange $range, array $filters): array
    {
        $rows = SaleLine::query()->whereNull('sale_lines.invoice_id')
            ->whereBetween('sale_lines.period', [$range->from->startOfMonth()->toDateString(), $range->to->toDateString()])
            ->when($filters['scope'] ?? null, fn (Builder $q, $ids) => $q->whereIn('sale_lines.distributor_id', $ids))
            ->when(str_starts_with((string) ($filters['account'] ?? ''), 'd:'), fn (Builder $q) => $q->where('sale_lines.distributor_id', (int) substr($filters['account'], 2)))
            ->when($filters['product'] ?? null, fn (Builder $q, $id) => $q->where('sale_lines.product_id', $id))
            ->when($filters['rep'] ?? null, fn (Builder $q, $id) => $q->where('mr.id', $id))
            ->join('customers', 'customers.id', '=', 'sale_lines.customer_id')
            ->join('distributors', 'distributors.id', '=', 'sale_lines.distributor_id')
            ->leftJoin('customer_medical_rep as cmr', 'cmr.customer_id', '=', 'customers.id')
            ->leftJoin('medical_reps as mr', 'mr.id', '=', DB::raw('CASE WHEN sale_lines.rep_source IS NULL THEN cmr.medical_rep_id ELSE sale_lines.credited_rep_id END'))->toBase()
            ->selectRaw(DistributorDiscount::sumSql().' AS discount')
            ->selectRaw('distributors.name AS distributor, customers.name AS customer, customers.area, customers.code, mr.name AS rep,
                SUM(sale_lines.units) AS units, SUM(sale_lines.bonus_units) AS bonus, SUM(sale_lines.value_tp) AS value_tp,
                SUM(sale_lines.sales_tax) AS sales_tax, SUM(sale_lines.withholding_tax) AS withholding_tax')
            ->groupBy('customers.id', 'distributors.name', 'customers.name', 'customers.area', 'customers.code', 'mr.id', 'mr.name')->orderByDesc('value_tp')->get()
            ->map(fn ($r) => ['net' => round($r->value_tp - $r->discount, 2), 'rep' => $r->rep ?? 'Not assigned'] + (array) $r);

        return ReportTable::make([
            'distributor' => ['Distributor', 'text'], 'customer' => ['Customer', 'text'], 'area' => ['Area', 'text'], 'code' => ['Code', 'text'], 'rep' => ['Medical rep', 'text'],
            'units' => ['Units', 'num'], 'bonus' => ['Bonus', 'num'], 'value_tp' => ['Gross sales', 'money'],
            'discount' => ['Discount (10%)', 'money'], 'net' => ['Net sales', 'money'],
            'sales_tax' => ['Sales tax', 'money'], 'withholding_tax' => ['WHT', 'money'],
        ], $rows);
    }
}
