<?php

namespace App\Modules\Sales\Repositories;

use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Repositories\ProductRepRepository;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Ledger\Repositories\DirectStatement;
use App\Modules\Payroll\Repositories\PackPreviewRepository;
use App\Modules\Payroll\Repositories\RepTargets;
use App\Modules\Sales\Support\ReportRange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Sales to end customers. Distributor shipments and payroll are independent of this report. */
class RepPerformanceRepository
{
    public function __construct(private readonly PackPreviewRepository $packs, private readonly DirectStatement $statement, private readonly RepTargets $targets) {}

    public function report(ReportRange $range, ?array $scope, ?int $rep, bool $personal, bool $ledger, bool $preview, bool $wholeFiles = false): array
    {
        abort_if($personal && ! $rep, 403);
        $links = DB::table('customer_medical_rep')->select('customer_id', 'medical_rep_id')
            ->union(ProductRepRepository::links(CarbonImmutable::today()));
        $assigned = DB::query()->fromSub($links, 'links')->join('customers as c', 'c.id', '=', 'links.customer_id')
            ->when($scope !== null, fn ($q) => $q->whereIn('c.distributor_id', $scope))
            ->when($personal, fn ($q) => $q->where('links.medical_rep_id', $rep))
            ->get(['links.medical_rep_id', 'links.customer_id']);

        // Resolve return holds across all reps for a customer/product before narrowing to one seller.
        $all = $this->packs->lines($range->from, $range->to, $scope, $personal || $scope === null ? $rep : null);
        // A monthly file cannot tell us how much was sold before a mid-month cutoff.
        if ($wholeFiles && ! $range->to->isLastOfMonth()) {
            $all = $all->reject(fn ($row) => $row['source'] === 'Distributor' && $row['month'] === $range->to->format('Y-m'));
        }
        $shares = ! $personal && $ledger ? $this->statement->repShares($scope, $range->to) : null;
        $roster = DB::table('medical_reps')->orderBy('name')
            ->when($personal, fn ($q) => $q->where('id', $rep))
            ->when(! $personal && $scope !== null, fn ($q) => $q->whereIn('id', $assigned->pluck('medical_rep_id')
                ->concat($all->pluck('rep_id'))->concat($shares?->keys() ?? [])->filter()->unique()->values()))
            ->pluck('name', 'id');
        abort_if($rep !== null && ! $roster->has($rep), 404);

        $credited = $all->whereNotNull('rep_id');
        $team = collect();
        if ($rep !== null) {
            $credited = $credited->where('rep_id', $rep);
            $assigned = $assigned->where('medical_rep_id', $rep);
        } else {
            $byRep = $credited->groupBy('rep_id');
            $assignments = $assigned->groupBy('medical_rep_id');
            $team = $roster->map(fn ($name, $id) => [
                'name' => $name,
                'outstanding' => $shares === null ? null : $shares->get($id, 0) / 100,
            ] + $this->repSummary($assignments->get($id, collect()), $byRep->get($id, collect()), $preview))->sortByDesc('net');
        }

        $totals = $this->repSummary($assigned, $credited, $preview);
        $totals['outstanding'] = $shares === null ? null : ($rep === null ? $shares->except([0])->sum() : $shares->get($rep, 0)) / 100;
        $products = $credited->groupBy('product_id')->map(fn ($rows) => ['name' => $rows->first()['product']] + $this->summary($rows, $preview))->sortByDesc('net');
        $months = $credited->groupBy('month')->sortKeysDesc()->map(fn ($rows, $month) => ['name' => CarbonImmutable::parse($month.'-01')->format('M Y')] + $this->summary($rows, $preview));
        $sources = $credited->groupBy('source')->map(fn ($rows, $source) => ['name' => $source] + $this->summary($rows, $preview));
        $review = $rep === null ? $all->whereNull('rep_id')->groupBy(fn ($r) => $r['month'].' · '.$r['distributor'].' · '.$r['reason'])
            ->map(fn ($rows, $label) => ['name' => $label] + $this->summary($rows, false)) : collect();
        $coverage = $personal ? collect() : $this->coverage($range, $scope, $wholeFiles);
        $customers = $rep ? $this->customers($assigned, $credited, $preview) : collect();
        // Monthly product targets are a pay figure: shown with the pack preview, for one rep.
        $targets = $rep && $preview ? $this->targets->for($credited, $range->from, $range->to) : null;

        return compact('roster', 'team', 'totals', 'products', 'months', 'sources', 'review', 'coverage', 'customers', 'rep', 'range', 'personal', 'preview', 'targets');
    }

    // Past buyers may now be assigned elsewhere. Compare identities, not counts.
    private function repSummary(Collection $assigned, Collection $lines, bool $preview): array
    {
        $ids = $assigned->pluck('customer_id')->unique();
        $buyers = $this->buyers($lines);

        return [
            'assigned' => $ids->count(),
            'without_purchase' => $ids->diff($buyers)->count(),
        ] + $this->summary($lines, $preview, $buyers);
    }

    private function buyers(Collection $lines): Collection
    {
        return $lines->groupBy('customer_id')->filter(fn ($rows) => $rows->sum('units') > 0)->keys();
    }

    private function summary(Collection $lines, bool $preview, ?Collection $buyers = null): array
    {
        $gross = round($lines->sum('gross'), 2);
        $discount = round($lines->sum('discount'), 2);
        $eligible = $lines->whereNull('reason');
        $direct = $lines->where('source', 'Direct');
        $net = round($gross - $discount, 2);
        $directNet = round($direct->sum('gross') - $direct->sum('discount'), 2);
        $data = [
            'units' => $lines->sum('units'), 'bonus' => $lines->sum('bonus'),
            'gross' => $gross, 'discount' => $discount, 'net' => $net, 'direct' => $directNet, 'reported' => round($net - $directNet, 2),
            'exfp' => round($lines->sum('exfp'), 2), 'eligible' => round($eligible->sum('exfp'), 2),
            'bought' => ($buyers ?? $this->buyers($lines))->count(),
            'held' => $lines->whereNotNull('reason')->where('units', '!=', 0)->count(),
        ];
        if ($preview) {
            $data['preview'] = round($eligible->sum('amount'), 2);
            $data['estimated'] = $eligible->where('estimated', true)->where('units', '!=', 0)->count();
        }

        return $data;
    }

    private function customers(Collection $assigned, Collection $credited, bool $preview): Collection
    {
        $byCustomer = $credited->groupBy('customer_id');
        $current = $assigned->pluck('customer_id')->flip();
        $ids = $current->keys()->concat($byCustomer->keys())->unique()->values();

        return DB::table('customers as c')->join('distributors as d', 'd.id', '=', 'c.distributor_id')
            ->whereIntegerInRaw('c.id', $ids)->orderBy('c.name')->get(['c.id', 'c.name', 'c.area', 'd.name as distributor'])
            ->map(fn ($c) => (array) $c + ['current' => $current->has($c->id)] + $this->summary($byCustomer->get($c->id, collect()), $preview))->sortByDesc('net');
    }

    /** A confirmed file is a whole month. List gaps only from go-live and within the selected scope. */
    private function coverage(ReportRange $range, ?array $scope, bool $wholeFiles): Collection
    {
        $distributors = Distributor::sendsFiles()->when($scope !== null, fn ($q) => $q->whereIn('id', $scope))->orderBy('name')->pluck('name', 'id');
        $until = $wholeFiles && ! $range->to->isLastOfMonth() ? $range->to->startOfMonth() : $range->to->addDay();
        $files = DB::table('imports')->whereIn('distributor_id', $distributors->keys())->where('status', ImportStatus::Confirmed->value)
            ->where('period', '<', $until->toDateString())->orderByDesc('period')->get(['period', 'distributor_id'])->groupBy('distributor_id');
        $expected = collect();
        for ($m = $range->from->max(CarbonImmutable::parse(config('pharmic.go_live'))->startOfMonth()); $m < $until; $m = $m->addMonth()) {
            $expected->put($m->format('Y-m'), $m->format('M Y'));
        }

        return $distributors->map(function ($name, $id) use ($files, $expected) {
            $seen = $files->get($id, collect())->map(fn ($r) => substr($r->period,0,7));

            return ['name' => $name, 'last' => $seen->isEmpty() ? 'None' : CarbonImmutable::parse($seen->first().'-01')->format('M Y'),
                'missing' => $expected->except($seen->all())->values()];
        });
    }
}
