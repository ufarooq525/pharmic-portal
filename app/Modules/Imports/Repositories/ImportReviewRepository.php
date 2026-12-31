<?php

namespace App\Modules\Imports\Repositories;

use App\Modules\Catalog\Models\Product;
use App\Modules\Distribution\Enums\BonusSource;
use App\Modules\Distribution\Models\Customer;
use App\Modules\Distribution\Models\MedicalRep;
use App\Modules\Imports\Bonus\ImportBonus;
use App\Modules\Imports\Models\Import;
use App\Modules\Sales\Support\DistributorDiscount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What an import will post once confirmed, worked out with the month's own rates: bonus by scheme
 * where the file has no bonus column, value, sales tax and withholding tax per line, and a status
 * per customer so the reviewer sees what needs a decision.
 */
class ImportReviewRepository
{
    /** Show each customer total once so the column can be summed without double counting. */
    public function salesRows(Import $import, array $data): iterable
    {
        foreach ($data['customers'] as $customer) {
            foreach ($customer['lines'] as $index => $line) {
                yield [$import->distributor->name, $import->period->format('Y-m'), $import->status->label(),
                    $customer['name'], $customer['code'], $line['product'] ?? $line['name_in_file'],
                    $line['units'], $line['bonus'], $line['value'], $line['discount'], $line['net'],
                    $index === 0 ? round($customer['net'], 2) : null];
            }
        }

        // The file's totals at the bottom, the same figures the review page shows.
        $t = $data['totals'];
        yield ['Total', '', '', ($n = count($data['customers'])).' '.str('customer')->plural($n), '', '', $t['units'], $t['bonus'],
            round($t['value'], 2), round($t['discount'], 2), round($t['net'], 2), round($t['net'], 2)];
    }

    public function build(Import $import): array
    {
        $period = CarbonImmutable::parse($import->period)->endOfMonth();
        $distributor = $import->distributor;
        $checkBonus = $distributor->bonus_source === BonusSource::File;
        $rows = $import->rows()->get();
        $credits = $import->isConfirmed() ? DB::table('sale_lines as sl')
            ->leftJoin('medical_reps as mr', 'mr.id', '=', 'sl.credited_rep_id')
            ->where('sl.import_id', $import->id)
            ->get(['sl.import_row_id', 'sl.rep_source', 'mr.name', 'sl.value_tp'])->keyBy('import_row_id') : collect();
        // Also the products the corrected lines were read as, to show the reading without a query per line.
        $products = Product::with('rates')->findMany($rows->pluck('product_id')->merge($rows->pluck('as_read.product_id'))->filter()->unique())->keyBy('id');
        $register = Customer::where('distributor_id', $import->distributor_id)->with('medicalReps:id,name')->get()->keyBy('match_key');
        $chosenReps = MedicalRep::whereIn('id', collect($import->customers)->pluck('rep_id')->filter()->all())->get(['id', 'name'])->keyBy('id');
        $bonuses = new ImportBonus($import, $rows, $products, $period);

        $grouped = $rows->groupBy(fn ($r) => Customer::matchKey($r->customer_code, $r->customer_name, $r->area));
        $totals = ['units' => 0, 'bonus' => 0, 'value' => 0, 'discount' => 0, 'net' => 0, 'sales_tax' => 0, 'withholding_tax' => 0];
        $customers = [];

        foreach ($import->customers as $index => $c) {
            $key = Customer::matchKey($c['code'] ?? null, $c['name'], $c['area'] ?? null);
            $known = $register->get($key);
            $flags = [];
            $lines = [];
            $sum = ['units' => 0, 'bonus' => 0, 'value' => 0, 'discount' => 0, 'net' => 0, 'sales_tax' => 0, 'withholding_tax' => 0];

            foreach ($grouped->get($key, collect()) as $row) {
                $product = $row->product_id ? $products->get($row->product_id) : null;
                $rate = $product?->rateOn($period);
                $decided = $bonuses->forRow($row);
                $scheme = $decided['scheme'];
                $bonus = $decided['bonus'];
                $posted = $credits->get($row->id);
                $value = (float) ($posted?->value_tp ?? $row->value ?? ($rate ? round($row->units * $rate->trade_price, 2) : 0));
                $discount = DistributorDiscount::amount($value);
                $net = round($value - $discount, 2);
                $st = $rate ? round($value * $rate->sales_tax_rate / 100, 2) : 0;
                $wht = $rate ? round($value * $rate->withholding_tax_rate / 100, 2) : 0;

                $note = null;
                if (! $product) {
                    $flags['unmapped'] = true;
                    $note = 'Product not linked yet';
                } elseif ($row->units < 0) {
                    $flags['return'] = true;
                    $note = 'Return: '.fmt_num(-$row->units).' units come back into stock';
                } elseif ($checkBonus && $row->bonus !== null && $row->units > 0 && (int) $row->bonus !== $scheme) {
                    $flags['bonus'] = true;
                    $note = 'Bonus '.fmt_num($row->bonus).' vs scheme '.$scheme;
                } elseif ($decided['rule'] === 'scheme' && $bonus > 0) {
                    $note = "Bonus by scheme {$rate->bonus_buy}+{$rate->bonus_free}";
                }

                // How the bonus is decided, in words, for checking against the PDF.
                $bonusWhy = $decided['why'];

                $lines[] = [
                    'credit' => $posted?->rep_source ? $posted : null,
                    'discount' => $discount, 'net' => $net,
                    'code_in_file' => $row->product_code, 'name_in_file' => $row->product_name, 'product' => $product?->name, 'units' => $row->units, 'bonus' => $bonus,
                    'value' => $value, 'sales_tax_rate' => $rate?->sales_tax_rate, 'sales_tax' => $st,
                    'withholding_tax_rate' => $rate?->withholding_tax_rate, 'withholding_tax' => $wht, 'note' => $note,
                    'bonus_in_file' => $row->bonus, 'scheme_bonus' => $scheme, 'bonus_why' => $bonusWhy, 'bonus_estimated' => $decided['estimated'],
                    'source_page' => $row->source_page, 'source_text' => $row->source_text,
                    // For correcting the line: what is stored (value empty = worked out from the rate), and what was read.
                    'id' => $row->id, 'product_id' => $row->product_id, 'value_in_file' => $row->value,
                    'edited' => $row->wasEdited(), 'added' => $row->wasAdded(),
                    'read_as' => $row->wasEdited() && $row->as_read ? 'Read from the PDF as '.$this->readAs($row->as_read, $products) : null,
                ];

                foreach (['units' => $row->units, 'bonus' => $bonus, 'value' => $value, 'discount' => $discount, 'net' => $net, 'sales_tax' => $st, 'withholding_tax' => $wht] as $k => $v) {
                    $sum[$k] += $v;
                }
            }

            foreach ($sum as $k => $v) {
                $totals[$k] += $v;
            }

            // The customer's own total as printed in the file (where the layout prints one): the lines read must add up to it.
            $file = ['units' => $c['file_units'] ?? null, 'bonus' => $c['file_bonus'] ?? null, 'value' => $c['file_value'] ?? null];
            $readValue = array_sum(array_map(fn ($r) => (float) ($r->value ?? 0), $grouped->get($key, collect())->all()));
            $totalOk = $file['units'] === null ? null
                : abs($file['units'] - $sum['units']) < 0.01 && ($file['value'] === null || $import->layout?->value === 'matrix' || abs($file['value'] - $readValue) < 1);

            // A new customer: the rep chosen while reviewing, given to it on confirming.
            $reps = $known?->medicalReps ?? $chosenReps->only([$c['rep_id'] ?? 0])->values();
            [$status, $tone] = match (true) {
                $totalOk === false => ['Total differs', 'bad'],
                isset($flags['unmapped']) => ['Link product', 'bad'],
                $known === null => ['New customer', 'info'],
                collect($lines)->contains(fn ($line) => $line['credit']?->rep_source === 'review') => ['Needs review', 'warn'],
                collect($lines)->contains(fn ($line) => $line['credit']?->rep_source === 'unassigned') => ['Needs rep', 'warn'],
                $reps->isEmpty() && ! collect($lines)->pluck('credit')->filter()->count() => ['Needs rep', 'warn'],
                $sum['units'] == 0 => ['No sale', 'mute'],
                isset($flags['return']) => ['Has return', 'info'],
                isset($flags['bonus']) => ['Bonus differs', 'warn'],
                default => ['Ready', 'ok'],
            };

            $customers[] = $sum + [
                'index' => $index, 'name' => $c['name'], 'code' => $c['code'] ?? null, 'area' => $c['area'] ?? null,
                'edited' => isset($c['original']),
                'read_as' => isset($c['original']) ? 'Read from the PDF as '.$c['original']['name']
                    .($c['original']['code'] ? ', code '.$c['original']['code'] : '').($c['original']['area'] ? ', '.$c['original']['area'] : '') : null,
                // In the register once a file with it is confirmed; until then there is no customer to give a rep.
                'customer_id' => $known?->id, 'rep_ids' => $reps->pluck('id')->values()->all(),
                'reps' => $reps->pluck('name')->join(', '), 'rep_on_confirm' => $known === null && $reps->isNotEmpty(),
                'status' => $status, 'tone' => $tone, 'attention' => $tone !== 'ok', 'lines' => $lines,
                'bonus_estimated' => collect($lines)->contains('bonus_estimated', true),
                'file_units' => $file['units'], 'file_bonus' => $file['bonus'], 'file_value' => $file['value'], 'read_value' => $readValue, 'total_ok' => $totalOk,
            ];
        }

        return [
            'customers' => $customers,
            'totals' => $totals,
            // Product names to link: from the customer file, and report products that match nothing yet.
            'unmapped' => $rows->whereNull('product_id')->pluck('product_name')->merge($bonuses->unmatchedReportNames())->unique()->values()->all(),
            'allocated' => $bonuses->isAllocated(),
            'reportProducts' => $bonuses->products(),
            'reportWarnings' => $bonuses->warnings(),
            'newCustomers' => collect($customers)->where('status', 'New customer')->count(),
            'bonusEditable' => $checkBonus,
        ];
    }

    /** "Wiz-G Tab, 10 units, 2 bonus, Rs 4,080": a line as the machine read it. */
    private function readAs(array $original, $products): string
    {
        $name = $original['product_id'] ? $products->get($original['product_id'])?->name : null;

        return ($name ?? $original['product_name']).', '.fmt_num($original['units']).' units'
            .($original['bonus'] !== null ? ', '.fmt_num($original['bonus']).' bonus' : '')
            .($original['value'] !== null ? ', Rs '.fmt_num($original['value']) : '');
    }
}
