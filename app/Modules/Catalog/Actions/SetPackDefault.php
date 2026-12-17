<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Illuminate\Support\Facades\DB;

class SetPackDefault extends Action
{
    public function handle(string $date, float $amount): void
    {
        MonthLock::assertOpen($date, 'the pack incentive');
        DB::table('pack_incentive_defaults')->upsert([
            ['effective_from' => $date, 'amount' => $amount],
        ], ['effective_from'], ['amount']);
        $this->log('Changed default incentive per pack', fmt_rs($amount, 2).' from '.$date);
    }
}
