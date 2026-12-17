<?php

namespace App\Modules\Sales\Actions;

use App\Modules\Distribution\Models\Distributor;
use App\Modules\Sales\Support\MonthLock;
use App\Support\Actions\Action;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class SaveDistributorOpening extends Action
{
    public function handle(Distributor $distributor, CarbonImmutable $month, array $entries): void
    {
        $this->transaction(function () use ($distributor, $month, $entries) {
            MonthLock::assertOpenFrom($month, 'distributor opening counts');
            Distributor::sendsFiles()->lockForUpdate()->findOrFail($distributor->id);
            $key = ['distributor_id' => $distributor->id, 'period' => $month->toDateString()];
            $table = DB::table('distributor_openings');
            $existing = (clone $table)->where($key)->pluck('packs', 'product_id');
            $changes = [];
            $clear = [];
            foreach ($entries as $entry) {
                $id = $entry['product'];
                $packs = $entry['packs'];
                $before = $existing->get($id);
                if ($before === null && $packs === null || $before !== null && $packs !== null && (float) $packs === (float) $before) {
                    continue;
                }
                if ($packs === null) {
                    $clear[] = $id;
                } else {
                    $changes[] = $key + ['product_id' => $id, 'packs' => $packs, 'created_at' => now(), 'updated_at' => now()];
                }
                $this->log('Distributor opening count', $distributor->name.' · '.$month->format('Y-m').' · Product #'.$id.' · '.($before ?? 'Auto').' → '.($packs ?? 'Auto'));
            }
            if ($changes) {
                $table->upsert($changes, ['distributor_id', 'period', 'product_id'], ['packs', 'updated_at']);
            }
            if ($clear) {
                $table->where($key)->whereIn('product_id', $clear)->delete();
            }
        });
    }
}
