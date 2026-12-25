<?php

namespace App\Modules\Payroll\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;

/**
 * Which incentive a month pays. Before the start month (or with none set): the product's incentive % of the
 * invoice Ex-FP value, from invoices. From it: the per-pack incentive on direct invoices and on distributor
 * customer-wise files, credited through customer and product rep assignments. Invoices to distributors then
 * name no rep.
 */
final class IncentiveBasis
{
    public static function packsFrom(): ?CarbonImmutable
    {
        $from = once(fn () => DB::table('company_settings')->value('pack_incentive_from'));

        return $from ? CarbonImmutable::parse($from)->startOfMonth() : null;
    }

    public static function perPack(CarbonImmutable $date): bool
    {
        $from = self::packsFrom();

        return $from !== null && $date->startOfMonth()->gte($from);
    }

    /** After the start month is saved, so this request sees it. */
    public static function forget(): void
    {
        Once::flush();
    }
}
