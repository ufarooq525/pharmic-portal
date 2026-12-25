<?php

namespace App\Modules\Billing\Repositories;

use App\Modules\Billing\Enums\InvoiceKind;
use App\Modules\Billing\Models\DummyInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;

class DummyInvoiceRepository
{
    public function __construct(private readonly InvoiceRepository $invoices) {}

    public function forMonth(CarbonImmutable $period, ?array $allowed, string $search): LengthAwarePaginator
    {
        return DummyInvoice::query()
            ->select(['number', 'bill_to', 'reference', 'issued_on', 'created_at', 'total'])
            ->where('issued_on', '>=', $period->startOfMonth()->toDateString())
            ->where('issued_on', '<', $period->startOfMonth()->addMonth()->toDateString())
            ->when($allowed !== null, fn ($q) => $q->whereIn('distributor_id', $allowed))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('bill_to', 'like', "%$search%")->orWhere('number', 'like', "%$search%")
                ->orWhere('reference', 'like', "%$search%")))
            ->orderByDesc('issued_on')->orderByDesc('id')->paginate(25)->withQueryString();
    }

    /** Keep only the printed figures. Cost, payroll and rep credit never enter this register. */
    public function quote(array $input, CarbonImmutable $date, float $discount): array
    {
        $items = $this->invoices->price($input, $date, InvoiceKind::Invoice, $discount, dummy: true);
        $lines = array_map(fn ($item) => Arr::only($item, [
            'product_id', 'product_name', 'units', 'bonus', 'bonus_price', 'rate', 'retail_price',
            'batch_number', 'expiry_date',
            'discount_percent', 'discount_amount', 'value', 'sales_tax_rate', 'sales_tax', 'withholding_tax_rate', 'withholding_tax', 'total',
        ]), $items);

        return ['lines' => $lines, 'totals' => $this->invoices->totals($lines), 'discount_percent' => $discount];
    }
}
