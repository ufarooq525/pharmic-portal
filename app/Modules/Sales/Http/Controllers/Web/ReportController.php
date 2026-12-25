<?php

namespace App\Modules\Sales\Http\Controllers\Web;

use App\Modules\Catalog\Repositories\ProductRepository;
use App\Modules\Distribution\Repositories\MedicalRepRepository;
use App\Modules\Ledger\Support\Account;
use App\Modules\Sales\Enums\ReportType;
use App\Modules\Sales\Http\Requests\ReportRequest;
use App\Modules\Sales\Repositories\ProfitRepository;
use App\Modules\Sales\Repositories\ReportRepository;
use App\Modules\Sales\Support\ReportRange;
use App\Support\Http\CsvDownload;
use App\Support\Paginate;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reports: what (the tab), when (a range) and for whom (customer, product, medical rep), with print and Excel. */
class ReportController
{
    private const PER_PAGE = 50;

    public function __construct(private readonly ReportRepository $reports) {}

    public function show(ReportRequest $request, ProductRepository $products, MedicalRepRepository $reps, string $type = 'summary'): View|RedirectResponse
    {
        $report = $this->report($request, $type);
        if ($saved = $request->savedChoices()) {
            return redirect()->route('reports.show', ['type' => $report->value] + $saved + $request->query());
        }
        $request->remember();
        $range = $request->range();
        $filters = $this->applicable($report, $request->filters());
        $data = $this->reports->build($report, $range, $filters);

        // Totals cover every row; the screen shows 50 rows a page (or the size the user picks). The Excel file has them all.
        $data['rows'] = Paginate::collection($data['rows'], self::PER_PAGE);
        $user = $request->user();

        return view('sales::report', $data + [
            'report' => $report,
            'type' => $report->value,
            'groups' => collect(ReportType::groups())->map(fn ($types) => array_values(array_filter($types, fn (ReportType $t) => ! $t->alsoNeeds() || $user->can($t->alsoNeeds()->value)))),
            'range' => $range,
            'presets' => ReportRange::PRESETS,
            'period' => $request->period(),
            'filters' => $filters,
            'customers' => Account::all($request->user()->visibleDistributorIds())->map(fn (Account $a) => (object) ['id' => $a->key(), 'name' => $a->name().($a->isDirectCustomer() ? ' (direct customer)' : '')])->values(),
            'products' => $products->all(['id', 'name'], orderBy: 'name'),
            'reps' => $reps->all(['id', 'name'], orderBy: 'name'),
        ]);
    }

    /** The same report as a CSV that opens straight in Excel. */
    public function export(ReportRequest $request, string $type): StreamedResponse
    {
        $report = $this->report($request, $type);
        $range = $request->range();
        $data = $this->reports->build($report, $range, $this->applicable($report, $request->filters()));
        $keys = array_keys($data['columns']);

        $rows = array_map(fn ($row) => array_map(fn ($key) => $row[$key] ?? '', $keys), $data['rows']);
        if ($report === ReportType::Profit) {
            foreach ($data['channels'] as $channel => $subtotal) {
                $label = ProfitRepository::CHANNELS[$channel].($channel === 'distributor' && ! $request->filters()['channel'] ? ' (not in sales total)' : ' subtotal');
                $rows[] = array_map(fn ($key) => $key === $keys[0] ? $label : ($subtotal[$key] ?? ''), $keys);
            }
        }
        $rows[] = array_map(fn ($key) => $key === $keys[0] ? ($data['totalsLabel'] ?? 'Total') : ($data['totals'][$key] ?? ''), $keys);

        if ($request->query('format') === 'pdf') {
            return \App\Support\Http\PdfDocument::table($report->value.'-'.$range->slug(), array_column($data['columns'], 0), $rows, $report->label().' · '.$range->label());
        }
        if ($report === ReportType::Profit) {
            $columns = array_map(fn ($column) => $column[0], $data['columns']);
            $dates = [$range->from->toDateString(), $range->to->toDateString()];

            return CsvDownload::make('profit-'.$request->filters()['group'].'-'.$range->slug().'.csv',
                ['From', 'Through', ...$columns], array_map(fn ($row) => [...$dates, ...$row], $rows));
        }

        // Retain the Lotvia monthly export name and main's range-based filenames.
        $brand = $range->preset === 'month' ? str(config('pharmic.brand'))->slug() : 'pharmic';

        return CsvDownload::make("{$brand}-{$report->value}-{$range->slug()}.csv", array_map(fn ($c) => $c[0] ?: ' ', $data['columns']), $rows);
    }

    private function report(ReportRequest $request, string $type): ReportType
    {
        $report = ReportType::tryFrom($type) ?? abort(404);
        abort_if($report->alsoNeeds() && ! $request->user()->can($report->alsoNeeds()->value), 403);

        return $report;
    }

    /** Only the choices this report uses (e.g. money owed by age has no product or rep). */
    private function applicable(ReportType $report, array $filters): array
    {
        return array_intersect_key($filters, array_flip([...$report->uses(), 'scope']));
    }
}
