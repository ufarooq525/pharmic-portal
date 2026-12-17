<?php

namespace App\Modules\Distribution\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SalaryRepository
{
    /** Latest applicable gross per rep. Fall back to the original base when no rate applies. */
    public function rates(CarbonImmutable $period, ?int $repId = null): Collection
    {
        $dates = DB::table('rep_salaries')->where('effective_from', '<=', $period->startOfMonth()->toDateString())
            ->when($repId, fn ($q) => $q->where('medical_rep_id', $repId))
            ->groupBy('medical_rep_id')->selectRaw('medical_rep_id, MAX(effective_from) AS starts');

        return DB::table('rep_salaries as s')->joinSub($dates, 'd', fn ($join) => $join
            ->on('s.medical_rep_id', '=', 'd.medical_rep_id')->on('s.effective_from', '=', 'd.starts'))
            ->pluck('gross', 's.medical_rep_id');
    }

    public function history(int $repId): Collection
    {
        return DB::table('rep_salaries')->where('medical_rep_id', $repId)->orderByDesc('effective_from')->get();
    }
}
