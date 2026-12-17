<?php

namespace App\Modules\Payroll\Repositories;

use App\Modules\Distribution\Models\Distributor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class DistributorIncentives
{
    public function __construct(private readonly PackPreviewRepository $preview) {}

    public function report(CarbonImmutable $period, array $filters): array
    {
        $month = $period->startOfMonth();
        $all = $this->preview->lines($month, $month->endOfMonth(), null, null, true);
        $options = [
            'distributor' => ['Distributor', Distributor::sendsFiles()->orderBy('name')->pluck('name', 'id')],
            'rep' => ['Medical rep', $all->mapWithKeys(fn ($row) => [$row['rep_id'] ?? 0 => $row['rep']])->sort()],
            'product' => ['Product', $all->pluck('product', 'product_id')->sort()],
            'customer' => ['Customer', $all->mapWithKeys(fn ($row) => [$row['customer_id'] => $row['customer'].' · '.$row['distributor']])->sort()],
        ];
        $lines = $all;
        $labels = [];
        foreach ($options as $key => [$label,$choices]) {
            if (isset($filters[$key])) {
                $id = (int) $filters[$key];
                $lines = $lines->filter(fn ($row) => (int) $row[$key.'_id'] === $id);
                $labels[] = $label.' · '.$choices->get($id, 'No matching sales');
            }
        }
        if (! empty($filters['review'])) {
            $lines = $lines->whereNotNull('reason');
            $labels[] = 'Held lines only';
        }
        $totals = $this->totals($lines);
        $summary = $lines->groupBy('distributor_id')->map(fn ($rows) => ['name' => $rows->first()['distributor']] + $this->totals($rows));
        $title = 'Distributor sales and pack preview · '.$period->format('F Y').($labels ? ' · '.implode(' · ', $labels) : '');

        return compact('options', 'lines', 'totals', 'summary', 'title');
    }

    private function totals(Collection $lines): array
    {
        $gross = round($lines->sum('gross'), 2);
        $discount = round($lines->sum('discount'), 2);

        return [
            'gross' => $gross, 'discount' => $discount, 'net' => round($gross - $discount, 2),
            'packs' => $lines->whereNull('reason')->sum('units'), 'held' => $lines->whereNotNull('reason')->count(),
            'preview' => round($lines->sum('amount'), 2),
        ];
    }

    public function rows(array $data): iterable
    {
        foreach ($data['lines'] as $row) {
            yield [$row['distributor'], $row['customer'], $row['product'], $row['rep'], $row['gross'], $row['discount'],
                round($row['gross'] - $row['discount'], 2), $row['units'], $row['bonus'], $row['rate'], $row['amount'],
                $row['reason'] ?? ($row['estimated'] ? 'Estimated rate' : 'Saved rate'), $row['reference']];
        }
        $t = $data['totals'];
        yield ['Total', '', '', '', $t['gross'], $t['discount'], $t['net'], '', '', '', $t['preview'], $t['held'].' held', ''];
    }
}
