<?php

namespace App\Modules\Distribution\Repositories;

use App\Modules\Ledger\Support\Account;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProductRepRepository
{
    /** Current product links only, ignoring superseded choices and resets. */
    public static function links(CarbonImmutable $asOf): Builder
    {
        $date = $asOf->toDateString();

        return DB::table('customer_product_reps as p')
            ->whereNotNull('p.medical_rep_id')->where('p.starts_on', '<=', $date)
            ->whereNotExists(fn ($later) => $later->selectRaw('1')->from('customer_product_reps as later')
                ->whereColumn('later.customer_id', 'p.customer_id')->whereColumn('later.product_id', 'p.product_id')
                ->whereColumn('later.starts_on', '>', 'p.starts_on')->where('later.starts_on', '<=', $date))
            ->select('p.customer_id', 'p.medical_rep_id');
    }

    public function history(int $customer): Collection
    {
        return DB::table('customer_product_reps as p')
            ->leftJoin('medical_reps as mr', 'mr.id', '=', 'p.medical_rep_id')
            ->where('p.customer_id', $customer)->orderByDesc('p.starts_on')
            ->get(['p.product_id', 'p.starts_on', 'mr.name'])->groupBy('product_id');
    }

    public function names(array $lines): Collection
    {
        return DB::table('medical_reps')->whereIn('id', array_column($lines, 'credited_rep_id'))->pluck('name', 'id');
    }

    /** The same assignment lookup for live prices and posting. Explicit "none" overrides every line. */
    public function invoice(Account $account, CarbonImmutable $date, array $lines, array $details): array
    {
        $selected = array_key_exists('medical_rep_id', $details);
        $fallback = $selected ? $details['medical_rep_id'] : $account->customer?->medicalReps()->where('is_active', true)->value('medical_reps.id');
        $overrides = [];
        if ($account->isDirectCustomer() && (! $selected || $fallback !== null)) {
            $overrides = $this->assignments([$account->customer->id], $date, array_column($lines, 'product_id'))[$account->customer->id] ?? [];
        }
        foreach ($lines as $key => $line) {
            $rep = $overrides[$line['product_id']]['rep'] ?? null;
            $lines[$key]['credited_rep_id'] = $rep ?? $fallback;
            $lines[$key]['rep_source'] = $rep ? 'product' : ($fallback ? ($selected ? 'invoice' : 'default') : 'unassigned');
        }

        return [$fallback, $lines];
    }

    /** No sale date in a monthly file. Compare the rep on day one with each subsequent change. */
    public function monthly(array $customerIds, CarbonImmutable $period): array
    {
        $defaults = DB::table('customer_medical_rep as c')->join('medical_reps as mr', 'mr.id', '=', 'c.medical_rep_id')
            ->whereIn('c.customer_id', $customerIds)->where('mr.is_active', true)->pluck('c.medical_rep_id', 'c.customer_id');
        $rules = $this->assignments($customerIds, $period->endOfMonth());
        $credits = [];
        foreach ($customerIds as $id) {
            $default = $defaults[$id] ?? null;
            $credits[$id]['default'] = ['credited_rep_id' => $default, 'rep_source' => $default ? 'default' : 'unassigned'];
            foreach ($rules[$id] ?? [] as $product => $rule) {
                $credit = $rule['rep'] ? ['credited_rep_id' => $rule['rep'], 'rep_source' => 'product'] : $credits[$id]['default'];
                foreach ($rule['previous'] as $prior) {
                    if (($prior ?? $default) !== $credit['credited_rep_id']) {
                        $credit = ['credited_rep_id' => null, 'rep_source' => 'review'];
                        break;
                    }
                }
                $credits[$id][$product] = $credit;
            }
        }

        return $credits;
    }

    /** One timeline per customer and product. A later entry supersedes the earlier one. */
    private function assignments(array $ids, CarbonImmutable $day, ?array $products = null): array
    {
        $rows = DB::table('customer_product_reps as p')
            ->leftJoin('medical_reps as mr', 'mr.id', '=', 'p.medical_rep_id')
            ->whereIn('p.customer_id', $ids)->where('p.starts_on', '<=', $day->toDateString())
            ->when($products, fn ($q) => $q->whereIn('p.product_id', $products))
            ->orderBy('p.starts_on')->get(['p.customer_id', 'p.product_id', 'p.starts_on', 'p.medical_rep_id', 'mr.is_active']);
        $first = $day->startOfMonth()->toDateString();
        $rules = [];
        foreach ($rows as $row) {
            $rule = $rules[$row->customer_id][$row->product_id] ?? ['rep' => null, 'previous' => []];
            if ($row->starts_on > $first) {
                $rule['previous'][] = $rule['rep'];
            }
            $rule['rep'] = $row->is_active ? $row->medical_rep_id : null;
            $rules[$row->customer_id][$row->product_id] = $rule;
        }

        return $rules;
    }
}
