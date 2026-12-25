<?php

namespace App\Modules\Sales\Enums;

use App\Modules\Access\Enums\Permission;
use App\Support\Enums\HasOptions;

/** The reports, all from the company's own invoices, payments and stock (Customers: the distributors' files, kept for checking). */
enum ReportType: string
{
    use HasOptions;

    case Summary = 'summary';
    case Profit = 'profit';
    case Sales = 'sales';
    case Accounts = 'accounts';
    case Incentive = 'incentive';
    case Months = 'months';
    case Invoices = 'invoices';
    case Bonus = 'bonus';
    case Taxes = 'taxes';
    case Aging = 'aging';
    case Stock = 'stock';
    case Customers = 'customers';

    public function label(): string
    {
        return match ($this) {
            self::Summary => 'Sales summary',
            self::Profit => 'Sales and gross profit',
            self::Sales => 'Sales by product',
            self::Accounts => 'Sales by customer',
            self::Incentive => 'Sales and incentive by medical rep',
            self::Months => 'Sales by month',
            self::Invoices => 'Invoice list',
            self::Bonus => 'Bonus given',
            self::Taxes => 'Sales tax and withholding tax',
            self::Aging => 'Money owed by age',
            self::Stock => 'Stock movement',
            self::Customers => 'Customer-wise sales (distributor files)',
        };
    }

    /** Short name on the report tabs. */
    public function tab(): string
    {
        return match ($this) {
            self::Summary => 'Summary', self::Profit => 'Profit', self::Sales => 'By product', self::Accounts => 'By customer', self::Incentive => 'By medical rep',
            self::Months => 'By month', self::Invoices => 'Invoice list', self::Bonus => 'Bonus', self::Taxes => 'Sales tax & WHT',
            self::Aging => 'Money owed by age', self::Stock => 'Stock movement', self::Customers => 'Customer-wise',
        };
    }

    /** The tabs, in groups. Customer-wise (distributor files) sits beside By medical rep, to verify reps' distributor sales. */
    public static function groups(): array
    {
        return [
            'Sales' => [self::Summary, self::Profit, self::Sales, self::Accounts, self::Incentive, self::Customers, self::Months, self::Invoices],
            'More' => [self::Bonus, self::Taxes, self::Aging, self::Stock],
        ];
    }

    /** A report built from another page's data needs that page's permission too. */
    public function alsoNeeds(): ?Permission
    {
        return match ($this) {
            self::Aging => Permission::LedgerView,
            self::Stock => Permission::StockView,
            self::Customers => Permission::ImportsView,
            default => null,
        };
    }

    /** Which choices apply: the range and the customer / product / medical rep filters. */
    public function uses(): array
    {
        return match ($this) {
            self::Profit => ['account', 'product', 'rep', 'channel', 'group'],
            self::Aging => ['account'],
            self::Stock => ['product'],
            self::Customers => ['account', 'product', 'rep'],
            default => ['account', 'product', 'rep'],
        };
    }
}
