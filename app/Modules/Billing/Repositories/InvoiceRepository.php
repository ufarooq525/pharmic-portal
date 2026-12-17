<?php

namespace App\Modules\Billing\Repositories;

use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Ledger\Support\Account;
use App\Support\Period;
use App\Support\Repositories\Repository;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/** Invoice queries: pricing the typed lines, a month's documents, totals, numbering. */
class InvoiceRepository extends Repository
{
    protected function model(): string
    {
        return Invoice::class;
    }

    /**
     * Prices the lines typed on an invoice, at each product's rate on the invoice date: trade price,
     * sales tax and withholding tax, plus Ex-FP, cost and the medical rep's incentive on the line. A return invoice's figures are negative: they take money off the account.
     *
     * @param  list<array{product_id: int, units: float, bonus: ?float}>  $input
     * @return list<array<string, mixed>>
     *
     * @throws DomainException when a product has no rate on that date
     */
    public function price(array $input, CarbonImmutable $date, InvoiceKind $kind): array
    {
        $products = Product::with('rates')->findMany(array_column($input, 'product_id'))->keyBy('id');
        $sign = $kind === InvoiceKind::ReturnInvoice ? -1 : 1;

        return array_map(function (array $line) use ($products, $date, $sign) {
            $product = $products[$line['product_id']];
            $rate = $product->rateOn($date)
                ?? throw new DomainException("No price is set for {$product->name} on {$date->format('j M Y')}. Add a rate starting on or before that date under Inventory → Products & prices.");
            $units = $sign * abs((float) $line['units']);
            $bonus = $sign * abs((float) ($line['bonus'] ?? 0));
            // Bonus is free unless a price per bonus unit is entered.
            $bonusPrice = abs((float) ($line['bonus_price'] ?? 0));
            $value = round($units * $rate->trade_price + $bonus * $bonusPrice, 2);
            $st = round($value * $rate->sales_tax_rate / 100, 2);
            $wht = round($value * $rate->withholding_tax_rate / 100, 2);

            return [
                'product_id' => $product->id, 'product_name' => $product->name,
                'units' => $units, 'bonus' => $bonus, 'bonus_price' => $bonusPrice, 'rate' => (float) $rate->trade_price,
                'value' => $value, 'sales_tax_rate' => (float) $rate->sales_tax_rate, 'sales_tax' => $st,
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

        return ['units' => $sum('units'), 'bonus' => $sum('bonus'), 'value' => $sum('value'), 'sales_tax' => $sum('sales_tax'), 'withholding_tax' => $sum('withholding_tax'), 'total' => $sum('total')];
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
            $q->with(['distributor:id,name,city,is_direct', 'customer:id,name,area', 'lines.creditedRep:id,name', 'medicalRep:id,name'])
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
