<?php

namespace App\Modules\Payroll\Repositories;

use App\Modules\Catalog\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Monthly product targets for one medical rep. A product's dated rate can set a target: a rep who sells
 * target_packs or more of it in a calendar month earns target_amount once for that month.
 *
 * Boxes counted are the rep's credited lines that also earn the pack incentive (PackPreviewRepository::lines
 * with no hold reason): direct invoices plus confirmed distributor customer-wise files, less matched returns,
 * without bonus boxes. Payroll adds the earned amount to the incentive (IncentiveRepository).
 */
class RepTargets
{
    /** Products with their dated rates: load once and pass to for() when it runs for several reps. */
    public function products(): Collection
    {
        return Product::with('rates')->orderBy('name')->get();
    }

    /** @param Collection<int, array> $lines one rep's credited lines in the dates */
    public function for(Collection $lines, CarbonImmutable $from, CarbonImmutable $to, ?Collection $products = null): array
    {
        $sold = $lines->whereNull('reason')->groupBy(fn ($r) => $r['month'].'|'.$r['product_id'])->map(fn ($rows) => (float) $rows->sum('units'));
        $months = collect();
        for ($m = $from->startOfMonth(); $m->lte($to); $m = $m->addMonth()) {
            $months->push($m);
        }

        $rows = ($products ?? $this->products())->map(function (Product $product) use ($sold, $months, $to) {
            $row = ['name' => $product->name, 'target_packs' => null, 'target_amount' => null, 'packs' => 0.0, 'months' => 0, 'reached' => 0, 'earned' => 0.0];
            foreach ($months as $month) {
                $rate = $product->rateOn($month->endOfMonth()->min($to));
                if (! $rate?->hasTarget()) {
                    continue;
                }
                $packs = $sold->get($month->format('Y-m').'|'.$product->id, 0.0);
                $row['target_packs'] = $rate->target_packs;
                $row['target_amount'] = $rate->target_amount;
                $row['packs'] += $packs;
                $row['months']++;
                if ($packs >= $rate->target_packs) {
                    $row['reached']++;
                    $row['earned'] += $rate->target_amount;
                }
            }

            return $row['months'] ? $row : null;
        })->filter()->values();

        return ['rows' => $rows, 'earned' => round($rows->sum('earned'), 2), 'months' => $months->count(),
            'in_progress' => ! $to->isLastOfMonth() || $to->endOfMonth()->gte(CarbonImmutable::today())];
    }
}
