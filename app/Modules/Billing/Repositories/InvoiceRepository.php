<?php

namespace App\Modules\Billing\Repositories;

use App\Models\User;
use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Repositories\PackRateRepository;
use App\Modules\Ledger\Support\Account;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Period;
use App\Support\Repositories\Repository;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Invoice queries: pricing the typed lines, a month's documents, totals, numbering. */
class InvoiceRepository extends Repository
{
    /** Last valid sale of each product, with all its lines. Never copy its bonus to the new draft. */
    public function previousSales(Account $account, CarbonImmutable $date, array $ids, ?int $except = null): array
    {
        $history = $account->invoices(Invoice::query())
            ->where('invoices.customer_id', $account->customer?->id)
            ->where('invoices.kind', InvoiceKind::Invoice)->where('invoices.status', InvoiceStatus::Issued)
            ->where('invoices.issued_on', '<=', $date->toDateString())
            ->when($except, fn ($query) => $query->where('invoices.id', '!=', $except))
            ->join('invoice_lines as l', 'l.invoice_id', '=', 'invoices.id')->whereIn('l.product_id', $ids)
            ->selectRaw('l.product_id, l.units, l.bonus, l.bonus_price, invoices.issued_on,
                DENSE_RANK() OVER (PARTITION BY l.product_id ORDER BY invoices.issued_on DESC, invoices.id DESC) AS recent');

        return DB::query()->fromSub($history, 'history')->where('recent', 1)
            ->get()->groupBy('product_id')->map(function ($lines) {
                $date = CarbonImmutable::parse($lines->first()->issued_on)->format('d M Y');
                $bonus = $lines->filter(fn ($line) => $line->bonus > 0)->groupBy('bonus_price')
                    ->map(fn ($group) => fmt_num($group->sum('bonus')).' bonus '.($group->first()->bonus_price > 0
                        ? 'at '.fmt_rs($group->first()->bonus_price, 2) : 'free'))->join(', ');

                return 'Last sale · '.$date.' · '.fmt_num($lines->sum('units')).' units · '.($bonus ?: 'No bonus');
            })->all();
    }

    public function forCorrection(int $id, User $user, bool $lock = false): Invoice
    {
        abort_unless($user->can('invoices.issue') && $user->can('invoices.cancel'), 403);
        $original = $this->scopeToDistributors(Invoice::query(), $user->visibleDistributorIds())
            ->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
        if ($original->kind !== InvoiceKind::Invoice || $original->status !== InvoiceStatus::Issued || ! $original->issued_on) {
            throw new DomainException('Only an issued sales invoice with an invoice date can be corrected.');
        }
        MonthLock::assertOpen($original->period, 'its invoices');

        return $original;
    }

    protected function model(): string
    {
        return Invoice::class;
    }

    /**
     * Prices the lines typed on an invoice, at each product's rate on the invoice date: trade price,
     * sales tax and withholding tax, plus Ex-FP, cost and the medical rep's incentive on the line. A return invoice's figures are negative: they take money off the account.
     * Each line takes its own TP discount %, or the invoice's % when it has none.
     *
     * @param  list<array{product_id: int, units: float, bonus: ?float}>  $input
     * @return list<array<string, mixed>>
     *
     * @throws DomainException when a product has no rate on that date
     */
    public function price(array $input, CarbonImmutable $date, InvoiceKind $kind, float $discountPercent = 0, bool $dummy = false): array
    {
        $valid = fn ($percent) => is_finite($percent) && $percent >= 0 && $percent <= 100 && round($percent, 2) === $percent;
        if (! $valid($discountPercent) || in_array(false, array_map(fn ($l) => $valid((float) ($l['discount_percent'] ?? 0)), $input), true)) {
            throw new DomainException('Enter a discount from 0 to 100 with up to two decimal places.');
        }
        $products = Product::with('rates')->findMany(array_column($input, 'product_id'))->keyBy('id');
        $packDefault = app(PackRateRepository::class)->defaultOn($date);
        $sign = $kind === InvoiceKind::ReturnInvoice ? -1 : 1;

        return array_map(function (array $line) use ($products, $date, $sign, $packDefault, $discountPercent, $dummy) {
            $product = $products[$line['product_id']];
            $rate = $product->rateOn($date)
                ?? throw new DomainException("No price is set for {$product->name} on {$date->format('j M Y')}. Add a rate starting on or before that date under Inventory → Products & prices.");
            $units = $sign * abs((float) $line['units']);
            $bonus = $sign * abs((float) ($line['bonus'] ?? 0));
            // Bonus is free unless a price per bonus unit is entered.
            $bonusPrice = abs((float) ($line['bonus_price'] ?? 0));
            // Apply the discount to signed billed TP only. A return reverses the discount too.
            $tradePrice = $dummy ? ($line['dummy_price'] ?? $rate->trade_price) : $rate->trade_price;
            $billed = $units * $tradePrice;
            $percent = isset($line['discount_percent']) ? (float) $line['discount_percent'] : $discountPercent;
            $discount = round($billed * $percent / 100, 2);
            $gross = round($billed + $bonus * $bonusPrice, 2);
            $value = round($gross - $discount, 2);
            $st = round($value * $rate->sales_tax_rate / 100, 2);
            $wht = round($value * $rate->withholding_tax_rate / 100, 2);

            return [
                'product_id' => $product->id, 'product_name' => $product->name,
                'batch_number' => $line['batch_number'] ?? null, 'expiry_date' => $line['expiry_date'] ?? null,
                'retail_price' => $rate->retail_price, 'pack_incentive' => $rate->pack_incentive ?? $packDefault,
                'units' => $units, 'bonus' => $bonus, 'bonus_price' => $bonusPrice, 'rate' => (float) $tradePrice,
                'discount_percent' => $percent, 'discount_amount' => $discount, 'value' => $value, 'sales_tax_rate' => (float) $rate->sales_tax_rate, 'sales_tax' => $st,
                'withholding_tax_rate' => (float) $rate->withholding_tax_rate, 'withholding_tax' => $wht,
                'total' => round($value + $st + $wht, 2),
                'exfp_price' => (float) $rate->exfp_price, 'cost_price' => (float) $rate->cost_price, 'incentive_rate' => (float) $rate->incentive_rate,
                'incentive' => round($units * $rate->exfp_price * $rate->incentive_rate / 100, 2),
            ];
        }, $input);
    }

    /**
     * Prices a transfer out: units at each product's trade price on the date, no bonus, and no sales tax
     * or withholding tax (nothing is sold). The value shows what was written off.
     *
     * @param  list<array{product_id: int, units: float}>  $input
     * @return list<array<string, mixed>>
     *
     * @throws DomainException when a product has no rate on that date
     */
    public function priceTransferOut(array $input, CarbonImmutable $date): array
    {
        $products = Product::with('rates')->findMany(array_column($input, 'product_id'))->keyBy('id');

        return array_map(function (array $line) use ($products, $date) {
            $product = $products[$line['product_id']];
            $rate = $product->rateOn($date)
                ?? throw new DomainException("No price is set for {$product->name} on {$date->format('j M Y')}. Add a rate starting on or before that date under Inventory → Products & prices.");
            $units = abs((float) $line['units']);
            $value = round($units * $rate->trade_price, 2);

            return [
                'product_id' => $product->id, 'product_name' => $product->name,
                'units' => $units, 'bonus' => 0.0, 'bonus_price' => 0.0, 'rate' => (float) $rate->trade_price, 'value' => $value,
                'sales_tax_rate' => 0.0, 'sales_tax' => 0.0, 'withholding_tax_rate' => 0.0, 'withholding_tax' => 0.0,
                'total' => $value,
                'exfp_price' => (float) $rate->exfp_price, 'cost_price' => (float) $rate->cost_price, 'incentive_rate' => 0.0, 'incentive' => 0.0,
            ];
        }, $input);
    }

    /** @param list<array<string, mixed>> $lines */
    public function totals(array $lines): array
    {
        $sum = fn ($k) => round(array_sum(array_column($lines, $k)), 2);

        return ['units' => $sum('units'), 'bonus' => $sum('bonus'), 'discount_amount' => $sum('discount_amount'), 'value' => $sum('value'), 'sales_tax' => $sum('sales_tax'), 'withholding_tax' => $sum('withholding_tax'), 'total' => $sum('total')];
    }

    /** Home and the work board always show the five newest documents. */
    public function recent(CarbonImmutable $period, ?array $distributorIds): Collection
    {
        return $this->scopeToDistributors($this->query(), $distributorIds)
            ->with(['distributor:id,name,city,is_direct', 'customer:id,name,area'])
            ->whereBetween('period', [Period::start($period), Period::end($period)])
            ->orderByDesc('issued_on')->orderByDesc('id')->limit(5)->get();
    }

    /**
     * The medical rep on each distributor's latest invoice (distributor id => rep id), so a new invoice to
     * that distributor starts with the same rep. A suggestion only: the form can change it.
     *
     * @return array<int, int>
     */
    public function lastRepByDistributor(?array $distributorIds): array
    {
        $latest = Invoice::query()->where('kind', 'invoice')->whereNull('customer_id')->whereNotNull('medical_rep_id')
            ->when($distributorIds !== null, fn ($q) => $q->whereIn('distributor_id', $distributorIds))
            ->selectRaw('distributor_id, MAX(id) AS id')->groupBy('distributor_id');

        return Invoice::query()->joinSub($latest, 'l', 'l.id', '=', 'invoices.id')->pluck('invoices.medical_rep_id', 'invoices.distributor_id')->map(fn ($v) => (int) $v)->all();
    }

    public function forMonth(CarbonImmutable $period, ?array $distributorIds, int $perPage = 25, ?Account $account = null, string $search = ''): LengthAwarePaginator
    {
        return $this->paginate($perPage, fn ($q) => $this->scopeToDistributors(
            $q->with(['distributor:id,name,city,is_direct', 'customer:id,name,area', 'lines.creditedRep:id,name', 'medicalRep:id,name', 'replacement:id,replaces_id,number', 'replaces:id,number'])
                ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                    ->whereLike('number', "%{$search}%")
                    ->orWhereHas('distributor', fn ($d) => $d->whereLike('name', "%{$search}%"))
                    ->orWhereHas('customer', fn ($c) => $c->whereLike('name', "%{$search}%"))))
                ->when($account, fn ($w) => $account->invoices($w))
                ->whereBetween('period', [Period::start($period), Period::end($period)])->orderByDesc('issued_on')->orderByDesc('id'),
            $distributorIds,
        ))->fragment('issued');
    }

    /** Count and total of the invoices issued for a month. @return array{count: int, total: float} */
    public function issuedSummary(CarbonImmutable $period, ?array $distributorIds): array
    {
        $row = $this->scopeToDistributors($this->query(), $distributorIds)
            ->where('kind', InvoiceKind::Invoice)->where('status', InvoiceStatus::Issued)
            ->whereBetween('period', [Period::start($period), Period::end($period)])
            ->toBase()->selectRaw('COUNT(*) AS n, COALESCE(SUM(total), 0) AS total')->first();

        return ['count' => (int) $row->n, 'total' => (float) $row->total];
    }

    /** Next running number for the month: INV-2610-0001, RET-2610-0001, CN-2610-0001, TO-2610-0001. Call inside a transaction. */
    public function nextNumber(InvoiceKind $kind, CarbonImmutable $period): string
    {
        $base = $kind->prefix().'-'.$period->format('ym').'-';
        $last = $this->query()->where('number', 'like', $base.'%')->lockForUpdate()->orderByDesc('number')->value('number');

        return $base.str_pad((string) ((int) substr((string) $last, -4) + 1), 4, '0', STR_PAD_LEFT);
    }
}
