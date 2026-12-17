<?php

namespace App\Modules\Catalog\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class PackRateRepository
{
    public const INITIAL = 25;

    public function defaultOn(CarbonImmutable $date): float
    {
        return (float) (DB::table('pack_incentive_defaults')->where('effective_from', '<=', $date->toDateString())
            ->orderByDesc('effective_from')->value('amount') ?? self::INITIAL);
    }
}
