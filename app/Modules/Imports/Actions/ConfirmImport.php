<?php

namespace App\Modules\Imports\Actions;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Repositories\PackRateRepository;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\Distributor;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Distribution\Repositories\ProductRepRepository;
use App\Modules\Imports\Bonus\ImportBonus;
use App\Modules\Imports\Enums\ImportStatus;
use App\Modules\Imports\Models\Import;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Posts a reviewed import: customer register and sale lines (with the month's prices and both tax
 * rates copied in). All or nothing. It does not move stock: stock leaves when the distributor is
 * invoiced. The file is what the distributor sold on, which feeds customers and the sales reports (statistics only: no stock, ledger or incentive).
 */
class ConfirmImport extends Action
{
    public function __construct(private readonly RevertImport $revert, private readonly ProductRepRepository $assignments) {}

    public function handle(Import $import, User $user): Import
    {
        MonthLock::assertOpen($import->period, 'a file for it');
        if ($import->status !== ImportStatus::NeedsReview) {
            throw new DomainException($import->isConfirmed() ? 'This import is already confirmed.' : 'This import is blocked by a failed check.');
        }

        if ($import->rows()->whereNull('product_id')->exists()) {
            throw new DomainException('Map every product name before confirming.');
        }

        $confirmed = DB::transaction(function () use ($import, $user) {
            // Two confirms at the same moment (double click, two tabs, web and API) must not post twice:
            // lock the distributor (one month-file posts at a time) and the import, then check again.
            Distributor::whereKey($import->distributor_id)->lockForUpdate()->first();
            if (Import::whereKey($import->id)->lockForUpdate()->first(['id', 'status'])?->status !== ImportStatus::NeedsReview) {
                throw new DomainException('This import was just confirmed by someone else. Refresh the page.');
            }
            $period = CarbonImmutable::parse($import->period);

            // Re-importing a month replaces the earlier confirmed file; it never doubles it.
            Import::where('distributor_id', $import->distributor_id)->whereDate('period', $period)
                ->where('status', ImportStatus::Confirmed)->get()->each(fn (Import $old) => $this->revert->handle($old, $user, log: false));

            $distributor = $import->distributor;
            $customers = $this->registerCustomers($import, $period);
            $credits = $this->assignments->monthly(array_values($customers), $period);
            $products = Product::with('rates')->findMany($import->rows()->distinct()->pluck('product_id'))->keyBy('id');
            $packDefault = app(PackRateRepository::class)->defaultOn($period->endOfMonth());
            $summary = ['lines' => 0, 'units' => 0, 'bonus' => 0, 'bonus_file' => 0, 'bonus_scheme' => 0, 'bonus_allocated' => 0, 'no_bonus_printed' => 0, 'returns' => 0, 'returned_units' => 0];

            foreach ($import->rows as $row) {
                $products[$row->product_id]->rateOn($period->endOfMonth())
                    ?? throw new DomainException("No price is set for {$products[$row->product_id]->name} in {$period->format('F Y')}. Add a rate starting on or before 1 {$period->format('M Y')} under Inventory → Products & prices, then confirm again.");
            }

            // The same decision the review page showed: printed, scheme, or shared out from the Sales & Stock report.
            $bonuses = new ImportBonus($import, $import->rows, $products, $period->endOfMonth());
            if ($unmatched = $bonuses->unmatchedReportNames()) {
                throw new DomainException('Link the Sales & Stock report’s '.implode(', ', array_map(fn ($n) => "“{$n}”", $unmatched)).' to a product before confirming.');
            }

            foreach ($import->rows as $row) {
                $rate = $products[$row->product_id]->rateOn($period->endOfMonth());
                $decided = $bonuses->forRow($row);
                $scheme = $decided['scheme'];
                $bonus = $decided['bonus'];
                $rule = $decided['rule'];
                $valueTp = $row->value ?? round($row->units * $rate->trade_price, 2);
                $valueExfp = round($row->units * $rate->exfp_price, 2);

                $customerId = $customers[$this->matchKey($row->customer_code, $row->customer_name, $row->area)];
                $credit = $credits[$customerId][$row->product_id] ?? $credits[$customerId]['default'];
                SaleLine::create($credit + [
                    'import_id' => $import->id,
                    'import_row_id' => $row->id,
                    'distributor_id' => $import->distributor_id,
                    'customer_id' => $customerId,
                    'product_id' => $row->product_id,
                    'period' => $period,
                    'units' => $row->units,
                    'bonus_units' => $bonus,
                    'bonus_from_file' => $rule === 'file',
                    // How the bonus was decided, kept for later checks: what the file printed, what the scheme gives, which rule won.
                    'bonus_in_file' => $row->bonus,
                    'scheme_bonus' => $scheme,
                    'bonus_rule' => $rule,
                    'bonus_target' => $decided['target'],
                    'trade_price' => $row->trade_price ?? $rate->trade_price,
                    'exfp_price' => $rate->exfp_price,
                    'cost_price' => $rate->cost_price,
                    'pack_incentive' => $rate->pack_incentive ?? $packDefault,
                    'value_tp' => $valueTp,
                    'value_exfp' => $valueExfp,
                    'sales_tax_rate' => $rate->sales_tax_rate,
                    'sales_tax' => round($valueTp * $rate->sales_tax_rate / 100, 2),
                    'withholding_tax_rate' => $rate->withholding_tax_rate,
                    'withholding_tax' => round($valueTp * $rate->withholding_tax_rate / 100, 2),
                    'incentive_rate' => $rate->incentive_rate,
                    'incentive' => round($valueExfp * $rate->incentive_rate / 100, 2),
                ]);

                $summary['lines']++;
                $summary['units'] += $row->units;
                $summary['bonus'] += $bonus;
                $summary[match ($rule) {
                    'scheme' => 'bonus_scheme', 'allocated' => 'bonus_allocated', default => 'bonus_file'
                }] += $bonus;
                $summary['no_bonus_printed'] += $rule === 'none' ? 1 : 0;
                if ($row->units < 0) {
                    $summary['returns']++;
                    $summary['returned_units'] += -$row->units;
                }
            }

            // The first confirmed file fixes the distributor's format; later files are checked against it.
            $distributor->layout ??= $import->layout;
            $distributor->header_name ??= $import->distributor_in_file ?: null;
            $distributor->save();

            $import->update(['status' => ImportStatus::Confirmed, 'confirmed_by' => $user->id, 'confirmed_at' => now()]);

            return [$import, $summary];
        });
        [$confirmed, $s] = $confirmed;

        // What was posted, in one line of the activity log, so a month can be checked later.
        $this->log('Confirmed import', "{$import->distributor->name}, {$import->period->format('F Y')}: {$s['lines']} lines, ".fmt_num($s['units']).' units, '
            .fmt_num($s['bonus']).' bonus ('.fmt_num($s['bonus_file']).' printed in the file, '.fmt_num($s['bonus_scheme']).' by scheme'
            .($s['bonus_allocated'] ? ', '.fmt_num($s['bonus_allocated']).' shared out from the Sales & Stock report' : '')
            .($s['no_bonus_printed'] ? ", {$s['no_bonus_printed']} lines with no bonus printed" : '').'), '
            .($s['returns'] ? "{$s['returns']} ".str('return')->plural($s['returns']).' ('.fmt_num($s['returned_units']).' units)' : 'no returns')
            .'; bonus rule: '.$import->distributor->bonus_source->label().'.');

        return $confirmed;

    }

    /**
     * Adds new customers and marks existing ones as seen this month.
     *
     * @return array<string, int> match key => customer id
     */
    private function registerCustomers(Import $import, CarbonImmutable $period): array
    {
        $customers = collect($import->customers);
        $keys = $customers->map(fn ($c) => $this->matchKey($c['code'] ?? null, $c['name'], $c['area'] ?? null));
        $existing = $keys->uniqueStrict()->chunk(500)
            ->flatMap(fn ($chunk) => Customer::where('distributor_id', $import->distributor_id)->whereIn('match_key', $chunk)->get())
            ->keyBy('match_key');
        $activeReps = MedicalRep::where('is_active', true)
            ->whereIntegerInRaw('id', $customers->pluck('rep_id')->filter()->unique())->pluck('id')->flip();

        $ids = [];
        foreach ($customers as $index => $c) {
            $key = $keys[$index];
            if (isset($ids[$key])) {
                continue;
            }
            // The unique distributor/key pair still resolves a concurrent registration.
            $customer = $existing->get($key) ?? Customer::query()->createOrFirst(
                ['distributor_id' => $import->distributor_id, 'match_key' => $key],
                ['code' => $c['code'] ?? null, 'name' => $c['name'], 'area' => $c['area'] ?? null, 'first_seen' => $period, 'last_seen' => $period],
            );

            // The rep chosen for a new customer while the file was reviewed (before its lines are credited below).
            if ($customer->wasRecentlyCreated && $activeReps->has($c['rep_id'] ?? null)) {
                $customer->medicalReps()->attach($c['rep_id'], ['share_percent' => 100]);
            }

            if ($customer->last_seen->lt($period)) {
                $customer->update(['last_seen' => $period]);
            }

            $ids[$key] = $customer->id;
        }

        return $ids;
    }

    private function matchKey(?string $code, string $name, ?string $area): string
    {
        return Customer::matchKey($code, $name, $area);
    }
}
